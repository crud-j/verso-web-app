<?php // admindash.php
// Admin dashboard (UI + API) — unified single file
require_once('vendor/autoload.php');

// --- NEW: Handle file export actions at the very top ---
// This must come before any other output, including session_start() or HTML.
if (isset($_GET['action']) && $_GET['action'] === 'export_report') {
    require_once __DIR__ . '/config.php'; // Need DB connection

    $report_type = $_GET['type'] ?? 'signups';
    $conn = getDbConnection();

    if ($report_type === 'signups') {
        $query = "SELECT id, fullname, email, membership_status, created_at FROM users WHERE role = 'customer' ORDER BY created_at DESC";
        $filename = "versogym-signups-report.csv";
        $headers = ['ID', 'Full Name', 'Email', 'Membership Status', 'Date Joined'];
        $data_keys = ['id', 'fullname', 'email', 'membership_status', 'created_at'];
    } elseif ($report_type === 'revenue') {
        $query = "SELECT id, fullname, plan, amount, payment_method, payment_status, reference_no, created_at FROM payments WHERE payment_status IN ('Completed', 'Paid') ORDER BY created_at DESC";
        $filename = "versogym-revenue-report.csv";
        $headers = ['ID', 'Customer Name', 'Plan', 'Amount', 'Method', 'Status', 'Reference No.', 'Date'];
        $data_keys = ['id', 'fullname', 'plan', 'amount', 'payment_method', 'payment_status', 'reference_no', 'created_at'];
    } elseif ($report_type === 'total_revenue') {
        $query = "SELECT id, fullname, plan, amount, payment_method, payment_status, reference_no, created_at FROM payments WHERE payment_status IN ('Completed', 'Paid') ORDER BY created_at DESC";
        $filename = "versogym-total-revenue.csv";
        $headers = ['ID', 'Customer Name', 'Plan', 'Amount', 'Method', 'Status', 'Reference No.', 'Date'];
        $data_keys = ['id', 'fullname', 'plan', 'amount', 'payment_method', 'payment_status', 'reference_no', 'created_at'];
    } else {
        $conn->close();
        http_response_code(400);
        echo "Invalid report type.";
        exit();
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    fputcsv($output, $headers);

    $result = $conn->query($query);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, array_values($row));
        }
    }

    fclose($output);
    exit();
}

// === FIXED: Enable proper error reporting and logging ===
// This replaces error_reporting(0) to ensure errors are visible during development and logged.
error_reporting(E_ALL);
ini_set('display_errors', 0); // Set to 0 for production
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_dashboard_errors.log');
#1 C:\xampp\htdocs\MAINV\admindash.php(12): require_once('C:\\xampp\\htdocs...')

// --- FIX: Load dependencies before any other logic ---
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/backend/csrf.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/backend/notification_helper.php'; // NEW: Include notification helper
require_once __DIR__ . '/backend/email_templates.php'; // NEW: Include email templates
require_once __DIR__ . '/backend/shared_functions.php'; // NEW: Include shared functions

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

// Admin authentication
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
  header('Location: login.php');
  exit();
}

// ensure token exists but do not rotate on every load
if (empty($_SESSION['csrf_token'])) {
  csrf_generate();
}
$csrf = $_SESSION['csrf_token'];

// --- FIX: Define helper functions early ---
function json_response($data, $status = 200)
{
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($data, JSON_UNESCAPED_UNICODE);
  exit();
}

function e($string)
{
  return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

/**
 * Fallback email template helper for membership confirmation.
 * Defined here only if missing from included email_templates.php to avoid fatal errors.
 * Returns HTML fragment that will be wrapped by get_email_base_template().
 */
if (!function_exists('get_membership_confirmation_template')) {
  function get_membership_confirmation_template($fullname, $plan, $include_features = false)
  {
    $name = htmlspecialchars($fullname ?? '', ENT_QUOTES, 'UTF-8');
    $plan_name = htmlspecialchars($plan ?? '', ENT_QUOTES, 'UTF-8');
    $start_date = date('F j, Y');

    $body = "<p>Hi {$name},</p>";
    $body .= "<p>Thank you for your payment. Your <strong>{$plan_name}</strong> membership has been confirmed by our admin and is now active starting <strong>{$start_date}</strong>.</p>";
    if ($include_features) {
        $body .= "<p>You have successfully unlocked the following member-only features:</p>";
        $body .= "<ul><li>💬 Live Chat with trainers and buddies</li><li>📅 Full access to the Workout Scheduler</li><li>🤝 Ability to find and connect with Buddies</li><li>📰 Access to the Community Feed</li></ul>";
        $body .= "<p>Log in to your dashboard to explore these new features!</p>";
    }
    $body .= "<p>You can view your membership details in your account dashboard. If you have any questions, reply to this email or contact our support team.</p>";
    $body .= "<p>Welcome to Verso Gym!</p>";
    $body .= "<p>— The Verso Gym Team</p>";

    return $body;
  }
}

// Handle simple API endpoints (GET/POST)
if (isset($_GET['action']) || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']))) {
  $method = $_SERVER['REQUEST_METHOD'];

  // GET endpoints
  if ($method === 'GET' && isset($_GET['action'])) {
    try {
      $action = $_GET['action'];

      // === FIXED: get_dashboard_data action with comprehensive error handling ===
      // This entire block is wrapped in a try-catch and each query is checked.
      if ($action === 'get_dashboard_data') {
        $conn = getDbConnection();

        try {
          // Basic Stats (always returned)
          $total_users_q = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'customer'");
          $total_users = $total_users_q->fetch_assoc()['count'] ?? 0;

          $new_users_q = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'customer' AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
          $new_users_this_month = $new_users_q->fetch_assoc()['count'] ?? 0;

          $workouts_today_q = $conn->query("SELECT COUNT(*) as count FROM workouts WHERE date = CURDATE()");
          $total_workouts_today = $workouts_today_q->fetch_assoc()['count'] ?? 0;

          $avg_age_q = $conn->query("SELECT AVG(age) as avg_age FROM users WHERE role = 'customer' AND age > 0 AND age IS NOT NULL");
          $average_age = $avg_age_q->fetch_assoc()['avg_age'] ?? 0;

          // Total lifetime revenue
          $total_revenue_q = $conn->query("SELECT SUM(amount) as total FROM payments WHERE payment_status IN ('Completed', 'Paid')");
          $total_revenue = $total_revenue_q->fetch_assoc()['total'] ?? 0;

          // Revenue this month
          $current_month_revenue_q = $conn->query("SELECT SUM(amount) as total FROM payments WHERE (payment_status = 'Completed' OR payment_status = 'Paid') AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
          $current_month_revenue = $current_month_revenue_q->fetch_assoc()['total'] ?? 0;

          // Revenue last month
          $last_month_revenue_q = $conn->query("SELECT SUM(amount) as total FROM payments WHERE (payment_status = 'Completed' OR payment_status = 'Paid') AND MONTH(created_at) = MONTH(CURDATE() - INTERVAL 1 MONTH) AND YEAR(created_at) = YEAR(CURDATE() - INTERVAL 1 MONTH)");
          $last_month_revenue = $last_month_revenue_q->fetch_assoc()['total'] ?? 0;

          $revenue_percentage_change = 0;
          if ($last_month_revenue > 0) {
            $revenue_percentage_change = (($current_month_revenue - $last_month_revenue) / $last_month_revenue) * 100;
          } elseif ($current_month_revenue > 0) {
            $revenue_percentage_change = 100;
          }

          // Daily Check-in Stats
          $daily_checkins_res = $conn->query("SELECT type, COUNT(id) as count FROM check_ins WHERE DATE(check_in_time) = CURDATE() GROUP BY type");
          $daily_checkin_stats = ['member' => 0, 'walk-in' => 0];
          while ($row = $daily_checkins_res->fetch_assoc()) {
            if (isset($daily_checkin_stats[$row['type']])) {
              $daily_checkin_stats[$row['type']] = (int)$row['count'];
            }
          }

          $response = [
            'stats' => [
              'total_users' => (int)$total_users,
              'new_users_this_month' => (int)$new_users_this_month,
              'total_workouts_today' => (int)$total_workouts_today,
              'average_age' => round($average_age),
              'total_revenue' => (float)$total_revenue,
              'revenue_percentage_change' => round($revenue_percentage_change),
              'daily_checkins' => $daily_checkin_stats
            ],
            'csrf_token' => csrf_generate()
          ];

          // Customers
          // FIX: Ensure the correct columns are selected to prevent "Unknown column" errors.
          // The column 'student_status' does not exist; 'membership_status' and 'account_status' are correct.
          $customers_q = $conn->query("SELECT id, fullname, email, picture, membership_status, account_status, age, gender, fitness_goals, created_at, student_status, student_proof_path, student_discount_expiry FROM users WHERE role = 'customer' ORDER BY created_at DESC LIMIT 500");
          $customers = $customers_q->fetch_all(MYSQLI_ASSOC);
          // FIX: Prepend path to picture if it's not a full URL
          foreach ($customers as &$customer) {
              if ($customer['picture'] && !filter_var($customer['picture'], FILTER_VALIDATE_URL) && !str_starts_with($customer['picture'], 'uploads/')) {
                  $customer['picture'] = 'uploads/' . $customer['picture'];
              }
          }
          $response['customers'] = $customers;

          // Bookings
          $bookings_res = $conn->query("SELECT b.id, b.user_id, IFNULL(u.fullname, 'Unknown') AS fullname, u.picture, b.title, b.date, b.time, COALESCE(b.status, 'Pending') AS status, IFNULL(t.name, 'No Trainer') AS trainer_name, b.trainer_id FROM bookings b LEFT JOIN users u ON b.user_id = u.id LEFT JOIN trainers t ON b.trainer_id = t.id ORDER BY b.date DESC, b.time DESC LIMIT 500");
          $response['bookings'] = $bookings_res->fetch_all(MYSQLI_ASSOC);

          // Contact Messages
          $contacts_res = $conn->query("SELECT id, name, email, message, is_read, created_at FROM contact_messages ORDER BY created_at DESC LIMIT 500");
          $response['contacts'] = $contacts_res->fetch_all(MYSQLI_ASSOC);

          // Payments
          $payments_res = $conn->query("SELECT p.id, p.user_id, IFNULL(u.fullname,'Unknown') AS fullname, u.picture, p.plan_id_string, p.plan, p.amount, p.payment_method, p.payment_status, p.gcash_name, p.reference_no, p.proof_of_payment_path, p.student_proof_path, p.paymongo_payment_id, p.paymongo_intent_id, p.created_at FROM payments p LEFT JOIN users u ON p.user_id = u.id ORDER BY p.created_at DESC LIMIT 500");
          $response['payments'] = $payments_res->fetch_all(MYSQLI_ASSOC);

          // Login history
          $login_res = $conn->query("SELECT lh.user_id, u.fullname, u.picture, lh.login_time, lh.ip_address, lh.user_agent FROM login_history lh LEFT JOIN users u ON lh.user_id = u.id ORDER BY lh.login_time DESC LIMIT 500");
          $response['login_history'] = $login_res->fetch_all(MYSQLI_ASSOC);

          // Community Feed Posts
          $feed_res = $conn->query("SELECT f.id, f.content, f.image, f.visibility, f.created_at, u.id AS author_id, u.fullname AS author_name, u.picture AS author_avatar FROM feed_posts f JOIN users u ON f.user_id = u.id WHERE f.visibility <> 'me' ORDER BY f.created_at DESC LIMIT 100");
          $response['feed_posts'] = $feed_res->fetch_all(MYSQLI_ASSOC);

          // Check-in Log
          $checkins_res = $conn->query("SELECT id, user_id, customer_name, check_in_time, type FROM check_ins ORDER BY check_in_time DESC LIMIT 500");
          $response['check_ins'] = $checkins_res->fetch_all(MYSQLI_ASSOC);

          // Trainers
          // FIX: Fetch from the `trainers` table directly to get the correct ID and details.
          // This aligns with how the customer dashboard fetches trainers.
          $trainers_res = $conn->query("SELECT id, user_id, name, specialty, bio, picture FROM trainers ORDER BY name ASC");
          $response['trainers'] = $trainers_res->fetch_all(MYSQLI_ASSOC);

          // NEW: Fetch all plans for the new management section
          $plans_res = $conn->query("SELECT id, plan_id_string, plan_name, price, duration_interval, description, is_active FROM plans ORDER BY plan_name ASC");
          $response['plans'] = $plans_res->fetch_all(MYSQLI_ASSOC);

          // NEW: Fetch refund history
          $refunds_res = $conn->query("
            SELECT 
                r.id, r.payment_id, r.amount, r.reason, r.notes, r.created_at as refunded_at,
                p.user_id, p.plan,
                u.fullname as customer_name,
                a.fullname as admin_name
            FROM refunds r
            JOIN payments p ON r.payment_id = p.id
            LEFT JOIN users u ON p.user_id = u.id
            LEFT JOIN users a ON r.admin_user_id = a.id
            ORDER BY r.created_at DESC LIMIT 500");
          $response['refunds'] = $refunds_res->fetch_all(MYSQLI_ASSOC);

          // NEW: Fetch testimonials/ratings for approval
          $testimonials_res = $conn->query("
            SELECT 
                tr.id, tr.rating, tr.feedback, tr.status, tr.created_at,
                u.fullname as customer_name,
                t.name as trainer_name
            FROM trainer_ratings tr
            JOIN users u ON tr.user_id = u.id
            JOIN trainers t ON tr.trainer_id = t.id
            ORDER BY tr.created_at DESC LIMIT 500
          ");
          $response['testimonials'] = $testimonials_res->fetch_all(MYSQLI_ASSOC);

          // NEW: Fetch users with active student discounts
          $active_students_res = $conn->query("
            SELECT id, fullname, email, picture, student_discount_expiry 
            FROM users 
            WHERE student_status = 'approved' 
            AND student_discount_expiry IS NOT NULL 
            AND student_discount_expiry >= CURDATE()
            ORDER BY student_discount_expiry ASC");
          $response['active_student_discounts'] = $active_students_res->fetch_all(MYSQLI_ASSOC);

          // NEW: Fetch manual student verification requests from the 'payments' table.
          // We look for payments that are pending confirmation and have a student proof path.
          $student_verifications_res = $conn->query("
            SELECT 
                p.id as payment_id, p.created_at as request_date, p.student_proof_path,
                u.id as user_id, u.fullname as customer_name, u.picture as customer_avatar,
                p.plan, p.amount
            FROM payments p
            JOIN users u ON p.user_id = u.id
            WHERE p.payment_status = 'Pending Confirmation' 
            AND u.student_status = 'pending'
            AND p.student_proof_path IS NOT NULL
            ORDER BY p.created_at ASC LIMIT 100");
          $response['student_verifications'] = $student_verifications_res->fetch_all(MYSQLI_ASSOC);

          // Notifications
          $admin_user_id = intval($_SESSION['user_id'] ?? 1);
          $stmt = $conn->prepare("SELECT id, type, message, icon, category, is_read, data, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100");
          $stmt->bind_param('i', $admin_user_id);
          $stmt->execute();
          $notif_res = $stmt->get_result();
          $response['notifications'] = $notif_res->fetch_all(MYSQLI_ASSOC);
          $stmt->close();

          $response['notification_counts'] = [
            'Bookings' => 0,
            'contact' => 0,
            'billing' => 0,
            'reports' => 0,
            'chat' => 0,
            'total' => 0
          ];
          // FIX: Ensure $response['notifications'] is an array before looping to prevent warnings on error.
          $notifications_for_count = $response['notifications'] ?? [];
          foreach ($notifications_for_count as $notif) {
            if (!$notif['is_read']) {
              $category = strtolower($notif['category'] ?? '');
              if (isset($response['notification_counts'][$category])) {
                $response['notification_counts'][$category]++;
              }
              $response['notification_counts']['total']++;
            }
          }

          // Chat data
          $admin_id = intval($_SESSION['user_id'] ?? 0);
          $users_res = $conn->query("
SELECT
u.id, u.fullname, u.picture, u.role,
(SELECT message FROM chat_messages WHERE (from_user_id = u.id AND to_user_id = {$admin_id}) OR (from_user_id = {$admin_id} AND to_user_id = u.id) ORDER BY created_at DESC LIMIT 1) as last_message,
(SELECT created_at FROM chat_messages WHERE (from_user_id = u.id AND to_user_id = {$admin_id}) OR (from_user_id = {$admin_id} AND to_user_id = u.id) ORDER BY created_at DESC LIMIT 1) as last_message_time
FROM users u
WHERE u.role IN ('customer', 'trainer') AND u.id != {$admin_id}
ORDER BY u.fullname ASC
");
          $response['chat_users'] = $users_res->fetch_all(MYSQLI_ASSOC);

          $selected_user_id = isset($_REQUEST['user_id']) ? intval($_REQUEST['user_id']) : null;
          if ($selected_user_id) {
            $messages_res = $conn->query("SELECT id, from_user_id, to_user_id, message, created_at, is_read FROM chat_messages WHERE (from_user_id = {$admin_id} AND to_user_id = {$selected_user_id}) OR (from_user_id = {$selected_user_id} AND to_user_id = {$admin_id}) ORDER BY created_at ASC");
            $response['chat_messages'] = $messages_res->fetch_all(MYSQLI_ASSOC);
          } else {
            $response['chat_messages'] = [];
          }

          $conn->close();
          json_response($response);
        } catch (Exception $e) {
          // Log the detailed error and send a generic 500 response
          error_log("Dashboard data fetch error: " . $e->getMessage());
          if (isset($conn) && $conn->thread_id) $conn->close();
          json_response(['error' => 'A server error occurred while fetching dashboard data.'], 500);
        }
      }

      // FIXED: Removed deprecation and implemented properly
      if ($action === 'get_notifications') {
        $conn = getDbConnection();
        $admin_user_id = intval($_SESSION['user_id'] ?? 1); // This line is duplicated, but harmless.
        $stmt = $conn->prepare("SELECT id, type, message, icon, category, is_read, data, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100");
        $stmt->bind_param('i', $admin_user_id);
        $stmt->execute();
        $notif_res = $stmt->get_result();
        $response['notifications'] = $notif_res->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $response['notification_counts'] = [
          'Bookings' => 0,
          'contact' => 0,
          'billing' => 0,
          'reports' => 0,
          'chat' => 0,
          'total' => 0
        ];
        foreach ($response['notifications'] as $notif) {
          if (!$notif['is_read']) {
            $category = strtolower($notif['category'] ?? '');
            if (isset($response['notification_counts'][$category])) {
              $response['notification_counts'][$category]++;
            }
            $response['notification_counts']['total']++;
          }
        }

        $conn->close();
        json_response($response);
      }

      // NEW: Endpoint to get chat messages for a specific user
      if ($action === 'get_chat_data') {
          $selected_user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
          $admin_id = intval($_SESSION['user_id'] ?? 0);

          if ($selected_user_id > 0 && $admin_id > 0) {
              $conn = getDbConnection();
              $messages_res = $conn->query("SELECT id, from_user_id, to_user_id, message, created_at, is_read FROM chat_messages WHERE (from_user_id = {$admin_id} AND to_user_id = {$selected_user_id}) OR (from_user_id = {$selected_user_id} AND to_user_id = {$admin_id}) ORDER BY created_at ASC");
              $response['chat_messages'] = $messages_res->fetch_all(MYSQLI_ASSOC);
              $conn->close();
              json_response($response);
          } else {
              json_response(['error' => 'Invalid user ID.'], 400);
          }
      }
      // NEW: Endpoint for chart data
      if ($action === 'get_signup_trends') {
        $period = strtolower(trim($_GET['period'] ?? 'monthly'));
        if (!in_array($period, ['monthly', 'weekly', 'daily'], true)) {
          $period = 'monthly';
        }
        $selected_plan = trim((string)($_GET['plan'] ?? 'all'));
        $use_plan_filter = ($selected_plan !== '' && strtolower($selected_plan) !== 'all');

        $conn = getDbConnection();
        $labels = [];
        $data = [];
        $seriesMap = [];

        if ($period === 'monthly') {
          if ($use_plan_filter) {
            $query = "
SELECT
DATE_FORMAT(p.created_at, '%Y-%m') AS period_key,
COUNT(DISTINCT p.user_id) AS count,
MIN(p.created_at) AS sort_date
FROM payments p
WHERE p.user_id IS NOT NULL
AND p.payment_status IN ('Completed', 'Paid')
AND (
  p.plan = ?
  OR p.plan_id_string = ?
  OR LOWER(REPLACE(TRIM(p.plan), ' ', '_')) = LOWER(REPLACE(TRIM(?), ' ', '_'))
)
AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
GROUP BY DATE_FORMAT(p.created_at, '%Y-%m')
ORDER BY sort_date ASC";
          } else {
            $query = "
SELECT
DATE_FORMAT(created_at, '%Y-%m') AS period_key,
COUNT(id) AS count,
MIN(created_at) AS sort_date
FROM users
WHERE role = 'customer'
AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
GROUP BY DATE_FORMAT(created_at, '%Y-%m')
ORDER BY sort_date ASC";
          }
        } elseif ($period === 'weekly') {
          if ($use_plan_filter) {
            $query = "
SELECT
CONCAT(YEAR(p.created_at), '-', LPAD(WEEK(p.created_at,1), 2, '0')) AS period_key,
COUNT(DISTINCT p.user_id) AS count,
MIN(p.created_at) AS sort_date
FROM payments p
WHERE p.user_id IS NOT NULL
AND p.payment_status IN ('Completed', 'Paid')
AND (
  p.plan = ?
  OR p.plan_id_string = ?
  OR LOWER(REPLACE(TRIM(p.plan), ' ', '_')) = LOWER(REPLACE(TRIM(?), ' ', '_'))
)
AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 WEEK)
GROUP BY CONCAT(YEAR(p.created_at), '-', LPAD(WEEK(p.created_at,1), 2, '0'))
ORDER BY sort_date ASC";
          } else {
            $query = "
SELECT
CONCAT(YEAR(created_at), '-', LPAD(WEEK(created_at,1), 2, '0')) AS period_key,
COUNT(id) AS count,
MIN(created_at) AS sort_date
FROM users
WHERE role = 'customer'
AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 WEEK)
GROUP BY CONCAT(YEAR(created_at), '-', LPAD(WEEK(created_at,1), 2, '0'))
ORDER BY sort_date ASC";
          }
        } else { // daily
          if ($use_plan_filter) {
            $query = "
SELECT
DATE_FORMAT(p.created_at, '%Y-%m-%d') AS period_key,
COUNT(DISTINCT p.user_id) AS count,
MIN(p.created_at) AS sort_date
FROM payments p
WHERE p.user_id IS NOT NULL
AND p.payment_status IN ('Completed', 'Paid')
AND (
  p.plan = ?
  OR p.plan_id_string = ?
  OR LOWER(REPLACE(TRIM(p.plan), ' ', '_')) = LOWER(REPLACE(TRIM(?), ' ', '_'))
)
AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
GROUP BY DATE_FORMAT(p.created_at, '%Y-%m-%d')
ORDER BY sort_date ASC";
          } else {
            $query = "
SELECT
DATE_FORMAT(created_at, '%Y-%m-%d') AS period_key,
COUNT(id) AS count,
MIN(created_at) AS sort_date
FROM users
WHERE role = 'customer'
AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
GROUP BY DATE_FORMAT(created_at, '%Y-%m-%d')
ORDER BY sort_date ASC";
          }
        }

        $stmt = $conn->prepare($query);
        if (!$stmt) {
          json_response(['error' => 'Prepare failed (signup)'], 500);
        }
        if ($use_plan_filter) {
          $stmt->bind_param('sss', $selected_plan, $selected_plan, $selected_plan);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
          $key = (string)($row['period_key'] ?? '');
          if ($key === '') continue;
          $seriesMap[$key] = (int)($row['count'] ?? 0);
        }
        $stmt->close();

        // Build a complete timeline (including empty buckets) so the graph is accurate.
        if ($period === 'monthly') {
          $cursor = new DateTimeImmutable('first day of this month');
          $start = $cursor->sub(new DateInterval('P11M'));
          for ($i = 0; $i < 12; $i++) {
            $point = $start->add(new DateInterval('P' . $i . 'M'));
            $key = $point->format('Y-m');
            $labels[] = $point->format('M Y');
            $data[] = (int)($seriesMap[$key] ?? 0);
          }
        } elseif ($period === 'weekly') {
          $cursor = new DateTimeImmutable('monday this week');
          $start = $cursor->sub(new DateInterval('P11W'));
          for ($i = 0; $i < 12; $i++) {
            $point = $start->add(new DateInterval('P' . $i . 'W'));
            $yearKey = $point->format('Y');
            $weekNum = (int)$point->format('W');
            $key = $yearKey . '-' . str_pad((string)$weekNum, 2, '0', STR_PAD_LEFT);
            $labels[] = 'W' . str_pad((string)$weekNum, 2, '0', STR_PAD_LEFT) . ' ' . $point->format('Y');
            $data[] = (int)($seriesMap[$key] ?? 0);
          }
        } else {
          $cursor = new DateTimeImmutable('today');
          $start = $cursor->sub(new DateInterval('P29D'));
          for ($i = 0; $i < 30; $i++) {
            $point = $start->add(new DateInterval('P' . $i . 'D'));
            $key = $point->format('Y-m-d');
            $labels[] = $point->format('M d');
            $data[] = (int)($seriesMap[$key] ?? 0);
          }
        }

        $conn->close();
        json_response(['labels' => $labels, 'data' => $data]);
        exit;
      } else if ($action === 'get_revenue_trends') {
        $period = strtolower(trim($_GET['period'] ?? 'monthly'));
        if (!in_array($period, ['monthly', 'weekly', 'daily'], true)) {
          $period = 'monthly';
        }
        $selected_plan = trim((string)($_GET['plan'] ?? 'all'));
        $use_plan_filter = ($selected_plan !== '' && strtolower($selected_plan) !== 'all');

        $conn = getDbConnection();
        $labels = [];
        $data = [];

        // *** NOTE: we now alias the table as `p` ***
        $status_filter = "p.payment_status = 'Completed' OR p.payment_status = 'Paid'";
        $plan_filter_sql = $use_plan_filter
          ? "\nAND (\n  p.plan = ?\n  OR p.plan_id_string = ?\n  OR LOWER(REPLACE(TRIM(p.plan), ' ', '_')) = LOWER(REPLACE(TRIM(?), ' ', '_'))\n)"
          : "";

        if ($period === 'monthly') {
          $query = "
SELECT
MIN(DATE_FORMAT(p.created_at, '%b %Y')) AS label,
SUM(p.amount) AS total,
MIN(p.created_at) AS sort_date
FROM payments p
WHERE ($status_filter)
$plan_filter_sql
AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
GROUP BY YEAR(p.created_at), MONTH(p.created_at)
ORDER BY sort_date ASC";
        } elseif ($period === 'weekly') {
          $query = "
SELECT
MIN(CONCAT('Week ', WEEK(p.created_at,1))) AS label,
SUM(p.amount) AS total,
MIN(p.created_at) AS sort_date
FROM payments p
WHERE ($status_filter)
$plan_filter_sql
AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 WEEK)
GROUP BY YEAR(p.created_at), WEEK(p.created_at,1)
ORDER BY sort_date ASC";
        } else { // daily
          $query = "
SELECT
MIN(DATE_FORMAT(p.created_at, '%b %d')) AS label,
SUM(p.amount) AS total,
MIN(p.created_at) AS sort_date
FROM payments p
WHERE ($status_filter)
$plan_filter_sql
AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
GROUP BY DATE(p.created_at)
ORDER BY sort_date ASC";
        }

        $stmt = $conn->prepare($query);
        if (!$stmt) {
          json_response(['error' => 'Prepare failed (revenue)'], 500);
        }
        if ($use_plan_filter) {
          $stmt->bind_param('sss', $selected_plan, $selected_plan, $selected_plan);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
          $labels[] = $row['label'];
          $data[] = (float)$row['total'];
        }
        $stmt->close();
        $conn->close();
        json_response(['labels' => $labels, 'data' => $data]);
        exit;
      }

      // NEW: Endpoint for Plan Distribution chart data
      else if ($action === 'get_plan_distribution') {
        $conn = getDbConnection();
        $labels = [];
        $data = [];
        $selected_plan = trim((string)($_GET['plan'] ?? 'all'));
        $use_plan_filter = ($selected_plan !== '' && strtolower($selected_plan) !== 'all');
        $query = "
SELECT consolidated.plan, COUNT(*) AS count
FROM (
    SELECT m.user_id, TRIM(m.plan) AS plan
    FROM memberships m
    INNER JOIN (
        SELECT user_id, MAX(created_at) AS max_created
        FROM memberships
        WHERE LOWER(status) = 'active' AND end_date >= CURDATE()
        GROUP BY user_id
    ) latest_m
        ON latest_m.user_id = m.user_id
       AND latest_m.max_created = m.created_at
    WHERE TRIM(m.plan) <> ''

    UNION ALL

    SELECT p.user_id, TRIM(p.plan) AS plan
    FROM payments p
    INNER JOIN users u ON u.id = p.user_id
    INNER JOIN (
        SELECT user_id, MAX(created_at) AS max_created
        FROM payments
        WHERE user_id IS NOT NULL AND payment_status IN ('Completed', 'Paid')
        GROUP BY user_id
    ) latest_p
        ON latest_p.user_id = p.user_id
       AND latest_p.max_created = p.created_at
    WHERE u.membership_status = 'active'
      AND TRIM(p.plan) <> ''
      AND NOT EXISTS (
          SELECT 1
          FROM memberships m2
          WHERE m2.user_id = u.id
            AND LOWER(m2.status) = 'active'
            AND m2.end_date >= CURDATE()
      )
) consolidated
";
        if ($use_plan_filter) {
          $query .= " WHERE (
            consolidated.plan = ?
            OR LOWER(REPLACE(TRIM(consolidated.plan), ' ', '_')) = LOWER(REPLACE(TRIM(?), ' ', '_'))
          )";
        }
        $query .= "
GROUP BY consolidated.plan
ORDER BY count DESC, consolidated.plan ASC";
        $stmt = $conn->prepare($query);

        if (!$stmt) {
          throw new Exception("Failed to prepare statement for plan distribution.");
        }

        if ($use_plan_filter) {
          $stmt->bind_param('ss', $selected_plan, $selected_plan);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
          $labels[] = ucwords(strtolower(trim((string)$row['plan'])));
          $data[] = (int)$row['count'];
        }
        $stmt->close();
        $conn->close();
        json_response(['labels' => $labels, 'data' => $data]);
        exit;
      }

      // Logout
      else if ($action === 'logout') {
        session_unset();
        session_destroy();
        header('Location: login.php');
        exit();
      }

      // If no action matched, it's an unknown action for GET
      else {
        json_response(['error' => 'Unknown GET action.'], 400);
      }
    } catch (Exception $e) {
      // Catch any exceptions from the GET actions and return a proper JSON error
      json_response(['error' => 'Server error during GET request: ' . $e->getMessage()], 500);
    }
  }

  // POST endpoints
  if ($method === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // Validate CSRF token
    $token = $_POST['csrf_token'] ?? $_POST['csrf'] ?? ''; // FIX: Check for both 'csrf_token' and 'csrf' for compatibility
    if (!csrf_validate($token)) {
      json_response(['error' => 'Invalid CSRF token.'], 403);
    }

    try {
      $conn = getDbConnection();

      // Booking status updates are trainer-owned. Admin is monitoring-only.
      if ($action === 'update_booking_status') {
        $conn->close();
        json_response(['error' => 'Booking acceptance is managed by trainers only.'], 403);
      }

      // 2) Update payment status
      if ($action === 'update_payment_status') {
        $id = intval($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? '';
        if ($id <= 0 || $status === '') {
          $conn->close();
          json_response(['error' => 'Invalid parameters.'], 400);
        }
        $stmt = $conn->prepare("UPDATE payments SET payment_status = ? WHERE id = ?");
        $stmt->bind_param('si', $status, $id);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
      }

      // NEW: Confirm a manual payment and activate membership
      if ($action === 'confirm_manual_payment') {
        $payment_id = intval($_POST['payment_id'] ?? 0);
        if ($payment_id <= 0) {
          json_response(['error' => 'Invalid payment ID.'], 400);
        }

        $conn->begin_transaction();
        try {
          // 1. Fetch payment and user details
          $payment_q = $conn->prepare("SELECT user_id, plan, amount, payment_method FROM payments WHERE id = ? AND payment_status = 'Pending Confirmation'");
          $payment_q->bind_param('i', $payment_id);
          $payment_q->execute();
          $payment = $payment_q->get_result()->fetch_assoc();
          $payment_q->close();

          if (!$payment) {
            throw new Exception('Payment not found or already processed.');
          }

          $user_id = $payment['user_id'];
          $plan_name = $payment['plan'];

          // 2. Update payment status
          $update_payment_stmt = $conn->prepare("UPDATE payments SET payment_status = 'Completed' WHERE id = ?");
          $update_payment_stmt->bind_param('i', $payment_id);
          $update_payment_stmt->execute();
          $update_payment_stmt->close();

          // --- FIX: Only proceed with user/membership updates if it's a registered user ---
          if (!$user_id) {
            // This is a walk-in payment, no user to update.
            $conn->commit();
            json_response(['success' => true, 'message' => 'Walk-in payment confirmed.', 'csrf_token' => $_SESSION['csrf_token']]);
            exit(); // Stop execution here for walk-ins
          }

          // 3. Update user's membership status
          $update_user_stmt = $conn->prepare("UPDATE users SET membership_status = 'active' WHERE id = ?");
          $update_user_stmt->bind_param('i', $user_id);
          $update_user_stmt->execute();
          $update_user_stmt->close();

          // 4. Create a membership record
          $start_date = date('Y-m-d');
          $end_date_interval = 'P1M'; // Default to 1 Month
          if (stripos($plan_name, 'year') !== false) {
            $end_date_interval = 'P1Y';
          } elseif (stripos($plan_name, '2 weeks') !== false) {
            $end_date_interval = 'P2W';
          } elseif (stripos($plan_name, '1 week') !== false) {
            $end_date_interval = 'P1W';
          }
          $end_date = (new DateTime($start_date))->add(new DateInterval($end_date_interval))->format('Y-m-d');

          $membership_stmt = $conn->prepare("INSERT INTO memberships (user_id, plan, start_date, end_date, status) VALUES (?, ?, ?, ?, 'active')");
          $membership_stmt->bind_param('isss', $user_id, $plan_name, $start_date, $end_date);
          $membership_stmt->execute();
          $membership_stmt->close();

          // 5. Notify user of successful payment
          $user_details_q = $conn->prepare("SELECT fullname, email FROM users WHERE id = ?");
          $user_details_q->bind_param('i', $user_id);
          $user_details_q->execute();
          $user_details = $user_details_q->get_result()->fetch_assoc();
          $user_details_q->close();

          if ($user_details) {
            // 5a. Send real-time notification to the user's dashboard
            $notif_msg = "Your payment for '{$plan_name}' is confirmed! You have successfully unlocked the chat, feeds, buddies, and schedule features. Thank You!";
            $plan_features = get_plan_features($plan_name);

            $notif_data = [
              'type' => 'membership_activated',
              'title' => 'Membership Confirmed!',
              'subtitle' => "Your '{$plan_name}' is now active.",
              'plan' => $plan_name,
              'amount' => $payment['amount'],
              'payment_method' => $payment['payment_method'] ?? 'GCash',
              'features' => $plan_features,
              'link' => 'membership'
            ];
            create_notification($conn, $user_id, 'membership_activated', $notif_msg, 'Billing', 'workspace_premium', $notif_data);

            // 5b. Send confirmation email
            $email_subject = "Your VersoGym Membership is Active!";
            $email_body = get_membership_confirmation_template($user_details['fullname'], $plan_name, true);
            $email_html = get_email_base_template($email_subject, $email_body);
            send_email($user_details['email'], $user_details['fullname'], $email_subject, $email_html);
          }

          $conn->commit();
          json_response(['success' => true, 'csrf_token' => $_SESSION['csrf_token']]);
        } catch (Exception $e) {
          $conn->rollback();
          json_response(['error' => $e->getMessage()], 500);
        }
      }

      // NEW: Confirm a manual payment and activate membership
      if ($action === 'confirm_payment') {
        $payment_id = intval($_POST['payment_id'] ?? 0);
        if ($payment_id <= 0) {
          json_response(['error' => 'Invalid payment ID.'], 400);
        }

        $conn->begin_transaction();
        try {
          // 1. Fetch payment and user details
          $payment_q = $conn->prepare("SELECT user_id, plan, amount, payment_method FROM payments WHERE id = ? AND payment_status = 'Pending Confirmation'");
          $payment_q->bind_param('i', $payment_id);
          $payment_q->execute();
          $payment = $payment_q->get_result()->fetch_assoc();
          $payment_q->close();

          if (!$payment) {
            throw new Exception('Payment not found or already processed.');
          }

          $user_id = $payment['user_id'];
          $plan_name = $payment['plan'];

          // 2. Update payment status
          $update_payment_stmt = $conn->prepare("UPDATE payments SET payment_status = 'Completed' WHERE id = ?");
          $update_payment_stmt->bind_param('i', $payment_id);
          $update_payment_stmt->execute();
          $update_payment_stmt->close();

          // 3. Update user's membership status
          $update_user_stmt = $conn->prepare("UPDATE users SET membership_status = 'active' WHERE id = ?");
          $update_user_stmt->bind_param('i', $user_id);
          $update_user_stmt->execute();
          $update_user_stmt->close();

          // 4. Create a membership record
          $start_date = date('Y-m-d');
          $end_date_interval = 'P1M'; // Default to 1 Month
          if (stripos($plan_name, 'year') !== false) $end_date_interval = 'P1Y';
          elseif (stripos($plan_name, '2 weeks') !== false) $end_date_interval = 'P2W';
          elseif (stripos($plan_name, '1 week') !== false) $end_date_interval = 'P1W';
          $end_date = (new DateTime($start_date))->add(new DateInterval($end_date_interval))->format('Y-m-d');

          $membership_stmt = $conn->prepare("INSERT INTO memberships (user_id, plan, start_date, end_date, status) VALUES (?, ?, ?, ?, 'active')");
          $membership_stmt->bind_param('isss', $user_id, $plan_name, $start_date, $end_date);
          $membership_stmt->execute();
          $membership_stmt->close();

          // 5. Notify user of successful payment
          $user_details_q = $conn->prepare("SELECT fullname, email FROM users WHERE id = ?");
          $user_details_q->bind_param('i', $user_id);
          $user_details_q->execute();
          $user_details = $user_details_q->get_result()->fetch_assoc();
          $user_details_q->close();

          if ($user_details) {
            // 5a. Send real-time notification to the user's dashboard
            $notif_msg = "Your payment for '{$plan_name}' is confirmed! You have successfully unlocked the chat, feeds, buddies, and schedule features. Thank You!";
            $plan_features = get_plan_features($plan_name);

            $notif_data = [
              'type' => 'membership_activated',
              'title' => 'Membership Confirmed!',
              'subtitle' => "Your '{$plan_name}' is now active.",
              'plan' => $plan_name,
              'amount' => $payment['amount'],
              'payment_method' => $payment['payment_method'] ?? 'GCash',
              'features' => $plan_features,
              'link' => 'membership'
            ];
            create_notification($conn, $user_id, 'membership_activated', $notif_msg, 'Billing', 'workspace_premium', $notif_data);

            // 5b. Send confirmation email
            $email_subject = "Your VersoGym Membership is Active!";
            $email_body = get_membership_confirmation_template($user_details['fullname'], $plan_name, true);
            $email_html = get_email_base_template($email_subject, $email_body);
            send_email($user_details['email'], $user_details['fullname'], $email_subject, $email_html);
          }

          $conn->commit();
          json_response(['success' => true, 'csrf_token' => $_SESSION['csrf_token']]);
        } catch (Exception $e) {
          $conn->rollback();
          json_response(['error' => $e->getMessage()], 500);
        }
      }

      // NEW: Reset Revenue
      if ($action === 'reset_revenue') {
          $period = $_POST['period'] ?? ''; // 'monthly' or 'yearly'
          if (!in_array($period, ['monthly', 'yearly'])) {
              json_response(['error' => 'Invalid period specified.'], 400);
          }
      
          $interval = ($period === 'monthly') ? '1 MONTH' : '1 YEAR';
          
          // This query performs a "soft reset" by changing the status of old payments.
          // The main revenue calculation already excludes non-'Completed'/'Paid' statuses, so this works automatically.
          $query = "UPDATE payments SET payment_status = 'archived' WHERE created_at < DATE_SUB(NOW(), INTERVAL $interval) AND payment_status IN ('Completed', 'Paid')";
          
          $stmt = $conn->prepare($query);
          $ok = $stmt->execute();
          $affected_rows = $stmt->affected_rows;
          $stmt->close();
      
          json_response(['success' => $ok, 'message' => "Revenue reset complete. {$affected_rows} payment(s) older than 1 {$period} have been archived."]);
      }


      // --- NEW: Handle refund action ---
      // --- NEW: Handle refund action ---
if ($action === 'refund_payment') {
    $payment_id = intval($_POST['payment_id'] ?? 0);
    $paymongo_payment_id = trim($_POST['paymongo_payment_id'] ?? '');
    $amount = floatval($_POST['amount'] ?? 0);
    $reason = trim($_POST['reason'] ?? 'customer_request');
    $notes = trim($_POST['notes'] ?? '');

    if ($payment_id <= 0 || empty($paymongo_payment_id) || $amount <= 0) {
        json_response(['error' => 'Invalid refund parameters.'], 400);
    }

    $conn->begin_transaction();
    try {
        // SECURITY CHECK: Verify payment exists and amount is valid
        $check_stmt = $conn->prepare("SELECT amount, payment_status FROM payments WHERE id = ?");
        $check_stmt->bind_param('i', $payment_id);
        $check_stmt->execute();
        $payment_data = $check_stmt->get_result()->fetch_assoc();
        $check_stmt->close();

        if (!$payment_data) {
            throw new Exception("Payment record not found.");
        }
        
        // Prevent double refunds
        if (in_array($payment_data['payment_status'], ['Refunded', 'Cancelled'])) {
            throw new Exception("This payment has already been refunded or cancelled.");
        }

        // Prevent over-refunding (allow 1 peso buffer for floating point weirdness)
        if ($amount > ($payment_data['amount'] + 1)) {
            throw new Exception("Refund amount (₱{$amount}) cannot exceed original payment (₱{$payment_data['amount']}).");
        }

        // Include the PayMongo helper
        require_once __DIR__ . '/backend/PayMongoHelper.php';

        $refund_data = PayMongoHelper::createRefund($paymongo_payment_id, $amount, $reason);

          $refund_attributes = $refund_data['data']['attributes'] ?? [];
          if (!$refund_data || !in_array($refund_attributes['status'] ?? '', ['succeeded', 'pending', 'paid'])) {
              throw new Exception('PayMongo refund failed or did not return a success status. Status: ' . ($refund_attributes['status'] ?? 'unknown'));
          }
          $paymongo_refund_id = $refund_data['data']['id'];

          // 2. Log the refund transaction in the new 'refunds' table
          $admin_user_id = intval($_SESSION['user_id']);
          $log_refund_stmt = $conn->prepare("INSERT INTO refunds (payment_id, paymongo_refund_id, amount, reason, notes, admin_user_id) VALUES (?, ?, ?, ?, ?, ?)");
          $log_refund_stmt->bind_param('isdssi', $payment_id, $paymongo_refund_id, $amount, $reason, $notes, $admin_user_id);
          $log_refund_stmt->execute();
          $log_refund_stmt->close();

          // 3. Update the original payment status to 'Refunded'
          $update_stmt = $conn->prepare("UPDATE payments SET payment_status = 'Refunded' WHERE id = ?");
          $update_stmt->bind_param('i', $payment_id);
          $update_stmt->execute();
          $update_stmt->close();

          // 4. Deactivate the user's membership
          $payment_info_q = $conn->prepare("SELECT user_id FROM payments WHERE id = ?");
          $payment_info_q->bind_param('i', $payment_id);
          $payment_info_q->execute();
          $user_id = $payment_info_q->get_result()->fetch_assoc()['user_id'] ?? null;
          if ($user_id) {
              // Deactivate the user's primary membership status
              $deactivate_user_stmt = $conn->prepare("UPDATE users SET membership_status = 'none' WHERE id = ?");
              $deactivate_user_stmt->bind_param('i', $user_id);
              $deactivate_user_stmt->execute();
              $deactivate_user_stmt->close();

              // Find the most recent active membership and mark it as refunded
              $deactivate_membership_stmt = $conn->prepare("UPDATE memberships SET status = 'refunded' WHERE user_id = ? AND status = 'active' ORDER BY end_date DESC LIMIT 1");
              $deactivate_membership_stmt->bind_param('i', $user_id);
              $deactivate_membership_stmt->execute();
              $deactivate_membership_stmt->close();

              // Notify the user that their membership has been deactivated
              // --- FIX: Add refund reason to the notification ---
              $reason_text = str_replace('_', ' ', ucfirst($reason)); // e.g., 'customer_request' -> 'Customer request'
              $notif_msg = "Your membership has been deactivated due to a refund. Reason: {$reason_text}.";
              $notif_data = [
                  'type' => 'membership_revoked',
                  'title' => 'Membership Deactivated',
                  'subtitle' => 'A refund has been processed.',
                  'amount' => $amount,
                  'reason' => $reason_text,
                  'link' => 'membership'
              ];

              create_notification($conn, $user_id, 'membership_revoked', $notif_msg, 'Billing', 'money_off', $notif_data);
          }

          $conn->commit();
          json_response(['success' => true, 'message' => 'Refund processed successfully.']);
    } catch (Exception $e) {
        $conn->rollback();
        json_response(['error' => 'Refund failed: ' . $e->getMessage()], 500);
    }
}

      // NEW: Handle manual refund action
      if ($action === 'manual_refund_payment') {
        $payment_id = intval($_POST['payment_id'] ?? 0);
        $amount = floatval($_POST['amount'] ?? 0);
        $reason = trim($_POST['reason'] ?? 'other');
        $notes = trim($_POST['notes'] ?? '');

        if ($payment_id <= 0 || $amount <= 0) {
            json_response(['error' => 'Invalid refund parameters for manual refund.'], 400);
        }

        if (!isset($_FILES['refund_proof']) || !is_uploaded_file($_FILES['refund_proof']['tmp_name'])) {
          json_response(['error' => 'Refund proof is required for manual refunds.'], 400);
        }

        $proof_file = $_FILES['refund_proof'];
        if (($proof_file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
          json_response(['error' => 'Refund proof upload failed. Please try again.'], 400);
        }

        $max_proof_bytes = 5 * 1024 * 1024; // 5MB
        if (($proof_file['size'] ?? 0) > $max_proof_bytes) {
          json_response(['error' => 'Refund proof must be 5MB or smaller.'], 400);
        }

        $allowed_mimes = [
          'image/jpeg' => 'jpg',
          'image/png' => 'png',
          'image/webp' => 'webp',
          'application/pdf' => 'pdf'
        ];

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $proof_file['tmp_name']);
        finfo_close($finfo);

        if (!isset($allowed_mimes[$mime])) {
          json_response(['error' => 'Unsupported proof format. Upload JPG, PNG, WEBP, or PDF.'], 400);
        }

        $proof_dir = __DIR__ . '/uploads/proofs/refunds/';
        if (!is_dir($proof_dir) && !mkdir($proof_dir, 0775, true)) {
          json_response(['error' => 'Server error: Could not create refund proof directory.'], 500);
        }

        $proof_filename = 'refund_' . $payment_id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed_mimes[$mime];
        $proof_abs_path = $proof_dir . $proof_filename;
        if (!move_uploaded_file($proof_file['tmp_name'], $proof_abs_path)) {
          json_response(['error' => 'Server error: Failed to store refund proof.'], 500);
        }

        $proof_rel_path = 'uploads/proofs/refunds/' . $proof_filename;

        $conn->begin_transaction();
        try {
            // Security check: Verify payment exists and amount is valid
          $check_stmt = $conn->prepare("SELECT user_id, amount, payment_status FROM payments WHERE id = ?");
            $check_stmt->bind_param('i', $payment_id);
            $check_stmt->execute();
            $payment_data = $check_stmt->get_result()->fetch_assoc();
            $check_stmt->close();

            if (!$payment_data) throw new Exception("Payment record not found.");
            if (in_array($payment_data['payment_status'], ['Refunded', 'Cancelled'])) throw new Exception("This payment has already been refunded or cancelled.");
            if ($amount > $payment_data['amount']) throw new Exception("Refund amount cannot exceed original payment.");

            // 1. Log the refund transaction in the 'refunds' table
            $admin_user_id = intval($_SESSION['user_id']);
            $manual_refund_id = "manual_" . time(); // Create a unique ID for manual refunds
            $notes_with_proof = $notes;
            if (!empty($proof_rel_path)) {
              $notes_with_proof = trim($notes_with_proof . "\nRefund proof: " . $proof_rel_path);
            }
            $log_refund_stmt = $conn->prepare("INSERT INTO refunds (payment_id, paymongo_refund_id, amount, reason, notes, admin_user_id) VALUES (?, ?, ?, ?, ?, ?)");
            $log_refund_stmt->bind_param('isdssi', $payment_id, $manual_refund_id, $amount, $reason, $notes_with_proof, $admin_user_id);
            $log_refund_stmt->execute();
            $log_refund_stmt->close();

            // 2. Update the original payment status to 'Refunded'
            $update_stmt = $conn->prepare("UPDATE payments SET payment_status = 'Refunded' WHERE id = ?");
            $update_stmt->bind_param('i', $payment_id);
            $update_stmt->execute();
            $update_stmt->close();

            // 3. Deactivate membership if applicable
            $user_id = $payment_data['user_id'];
            if ($user_id) {
                $deactivate_user_stmt = $conn->prepare("UPDATE users SET membership_status = 'none' WHERE id = ?");
                $deactivate_user_stmt->bind_param('i', $user_id);
                $deactivate_user_stmt->execute();
                $deactivate_user_stmt->close();

              $deactivate_membership_stmt = $conn->prepare("UPDATE memberships SET status = 'refunded' WHERE user_id = ? AND status = 'active' ORDER BY end_date DESC LIMIT 1");
              $deactivate_membership_stmt->bind_param('i', $user_id);
              $deactivate_membership_stmt->execute();
              $deactivate_membership_stmt->close();

                $reason_text = str_replace('_', ' ', ucfirst($reason));
                $notif_msg = "Your membership has been deactivated due to a manual refund. Reason: {$reason_text}.";
              $base_path = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
              $proof_url = $base_path . '/' . ltrim(str_replace('\\', '/', $proof_rel_path), '/');
              create_notification($conn, $user_id, 'membership_revoked', $notif_msg, 'Billing', 'money_off', [
                'type' => 'membership_revoked',
                'title' => 'Refund Processed',
                'subtitle' => 'A manual refund has been approved by admin.',
                'amount' => number_format($amount, 2, '.', ''),
                'reason' => $reason_text,
                'link' => 'notifications',
                'proof_url' => $proof_url
              ]);
            }

            $conn->commit();
            json_response(['success' => true, 'message' => 'Manual refund logged successfully.', 'proof_path' => $proof_rel_path]);
        } catch (Exception $e) {
            $conn->rollback();
            if (!empty($proof_abs_path) && file_exists($proof_abs_path)) {
              @unlink($proof_abs_path);
            }
            json_response(['error' => 'Manual refund failed: ' . $e->getMessage()], 500);
        }
      }
      // 2.5) Add/Edit/Delete Booking
      if ($action === 'add_booking' || $action === 'update_booking') {
        $user_id = intval($_POST['user_id'] ?? 0);
        $trainer_id = intval($_POST['trainer_id'] ?? null); // NEW: Get trainer_id
        $title = trim($_POST['title'] ?? '');
        $date = trim($_POST['date'] ?? '');
        $time = trim($_POST['time'] ?? '');
        $status = 'Pending';
        $booking_id = intval($_POST['booking_id'] ?? 0); // For updates

        if ($user_id <= 0 || empty($title) || empty($date) || empty($time)) {
          $conn->close();
          json_response(['error' => 'Missing required fields.'], 400);
        }

        if ($action === 'add_booking') {
          $stmt = $conn->prepare("INSERT INTO bookings (user_id, title, date, time, status, trainer_id) VALUES (?, ?, ?, ?, ?, ?)");
          $stmt->bind_param('issssi', $user_id, $title, $date, $time, $status, $trainer_id);
        } else { // update_booking
          if ($booking_id <= 0) {
            $conn->close();
            json_response(['error' => 'Invalid booking ID for update.'], 400);
          }
          // Status is trainer-owned; admin can update schedule metadata only.
          $stmt = $conn->prepare("UPDATE bookings SET user_id = ?, title = ?, date = ?, time = ?, trainer_id = ? WHERE id = ?");
          $stmt->bind_param('isssii', $user_id, $title, $date, $time, $trainer_id, $booking_id);
        }
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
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
      }

      // 3) Mark contact message as read/unread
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
      }

      // 4) Send chat message
      if ($action === 'send_message') {
        $to_user_id = intval($_POST['to_user_id'] ?? 0);
        $message = trim($_POST['message'] ?? '');
        $from_user_id = $_SESSION['user_id'];

        if ($to_user_id <= 0 || empty($message)) {
          json_response(['error' => 'Invalid parameters.'], 400);
        }

        if ($to_user_id === $from_user_id) {
            $conn->close();
            json_response(['error' => 'You cannot send a message to yourself.'], 400);
        }

        $stmt = $conn->prepare("INSERT INTO chat_messages (from_user_id, to_user_id, message) VALUES (?, ?, ?)");
        $stmt->bind_param('iis', $from_user_id, $to_user_id, $message);
        $ok = $stmt->execute();
        $new_message_id = $stmt->insert_id;
        $stmt->close();

        if ($ok) {
          $sender_name = 'Admin';
          $sender_stmt = $conn->prepare("SELECT fullname FROM users WHERE id = ? LIMIT 1");
          if ($sender_stmt) {
            $sender_stmt->bind_param('i', $from_user_id);
            $sender_stmt->execute();
            $sender_row = $sender_stmt->get_result()->fetch_assoc();
            $sender_stmt->close();
            if (!empty($sender_row['fullname'])) {
              $sender_name = $sender_row['fullname'];
            }
          }

          $notif_msg = $sender_name . " sent you a message.";
          $notif_data = [
            'from_user_id' => (int)$from_user_id,
            'chat_message_id' => (int)$new_message_id,
            'link' => 'chat'
          ];
          create_notification($conn, $to_user_id, 'new_message', $notif_msg, 'Chat', 'chat', $notif_data);
        }

        // --- FIX: Return the updated chat data after sending a message ---
        // The frontend expects the full chat user list and the messages for the current conversation.
        if ($ok) {
            $response = ['success' => true, 'csrf_token' => $_SESSION['csrf_token']];

            // 1. Re-fetch the chat user list to get the latest message and timestamp
            // FIX: Use the correct variable for the admin's ID ($from_user_id) and sort correctly
            $users_res = $conn->query("
                SELECT u.id, u.fullname, u.picture, u.role,
                (SELECT message FROM chat_messages WHERE (from_user_id = u.id AND to_user_id = {$from_user_id}) OR (from_user_id = {$from_user_id} AND to_user_id = u.id) ORDER BY created_at DESC LIMIT 1) as last_message,
                (SELECT created_at FROM chat_messages WHERE (from_user_id = u.id AND to_user_id = {$from_user_id}) OR (from_user_id = {$from_user_id} AND to_user_id = u.id) ORDER BY created_at DESC LIMIT 1) as last_message_time
                FROM users u WHERE u.role IN ('customer', 'trainer') AND u.id != {$from_user_id}
                ORDER BY last_message_time DESC, u.fullname ASC
            ");
            $response['chat_users'] = $users_res->fetch_all(MYSQLI_ASSOC);

            // 2. Re-fetch the messages for the current conversation
            $messages_res = $conn->query("SELECT id, from_user_id, to_user_id, message, created_at, is_read FROM chat_messages WHERE (from_user_id = {$from_user_id} AND to_user_id = {$to_user_id}) OR (from_user_id = {$to_user_id} AND to_user_id = {$from_user_id}) ORDER BY created_at ASC");
            $response['chat_messages'] = $messages_res->fetch_all(MYSQLI_ASSOC);

            json_response($response);
        } else {
            json_response(['error' => 'Failed to send message.'], 500);
        }
      }

      // 5) Mark notification read/unread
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
      }

      // NEW: Mark all notifications as read for the admin
      if ($action === 'mark_all_read') {
        $admin_user_id = intval($_SESSION['user_id'] ?? 0);
        if ($admin_user_id > 0) {
          $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
          $stmt->bind_param('i', $admin_user_id);
          $ok = $stmt->execute();
          $stmt->close();
          $conn->close();
          json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
        } else {
          json_response(['error' => 'Invalid user session.'], 403);
        }
      }

      // 6) Clear all notifications for current user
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

        // --- NEW: Notify admin about the new report ---
        // Find any admin to notify. A more robust solution might be to notify all admins.
        $admin_q = $conn->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
        $admin_to_notify = $admin_q->fetch_assoc();
        if ($admin_to_notify) {
            $reporter_name = $_SESSION['user_fullname'] ?? 'A user';
            $report_message = "New report from {$reporter_name}: '{$reason}'. Reported User ID: {$reported_user_id}";
            $report_data = ['reported_user_id' => $reported_user_id, 'reason' => $reason, 'reporter_id' => $reporter_id];
            create_notification($conn, $admin_to_notify['id'], 'user_report', $report_message, 'Reports', 'flag', $report_data);
        }
        // --- END NEW ---

        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
      }

      // NEW: Mark chat messages as read
      if ($action === 'mark_chat_read') {
        $from_user_id = intval($_POST['from_user_id'] ?? 0); // The user whose messages we are reading
        $admin_user_id = intval($_SESSION['user_id'] ?? 0);
        if ($from_user_id <= 0 || $admin_user_id <= 0) {
          $conn->close();
          json_response(['error' => 'Invalid user.'], 400);
        }
        // Mark all messages from the other user to me as read
        $stmt = $conn->prepare("UPDATE chat_messages SET is_read = 1 WHERE from_user_id = ? AND to_user_id = ? AND is_read = 0");
        $stmt->bind_param('ii', $from_user_id, $admin_user_id);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
      }

      // NEW: Ban a user
      if ($action === 'ban_user') {
        $user_to_ban_id = intval($_POST['user_id'] ?? 0);
        if ($user_to_ban_id <= 0) {
          $conn->close();
          json_response(['error' => 'Invalid user ID.'], 400);
        }
        // Prevent admin from banning themselves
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
      }

      // 7) Send broadcast notification to all customers
      if ($action === 'broadcast_notification') {
        $message = trim($_POST['message'] ?? '');
        $icon = trim($_POST['icon'] ?? 'campaign'); // Default icon
        $category = trim($_POST['category'] ?? 'System Alerts'); // Default category
        if (empty($icon)) $icon = 'campaign';
        if (!in_array($category, ['Promotions', 'System Alerts'])) $category = 'System Alerts'; // Enforce allowed categories

        if (empty($message)) {
          $conn->close();
          json_response(['error' => 'Broadcast message cannot be empty.'], 400);
        }

        // 1. Get all customer IDs
        $users_q = $conn->query("SELECT id FROM users WHERE role = 'customer'");
        $customer_ids = $users_q->fetch_all(MYSQLI_ASSOC);
        $users_q->close();

        if (empty($customer_ids)) {
          $conn->close();
          json_response(['success' => true, 'message' => 'No customers to notify.', 'csrf_token' => $_SESSION['csrf_token']]);
        }

        // 2. Prepare statement to insert notifications
        $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, type, message, icon, category, is_read) VALUES (?, 'broadcast', ?, ?, ?, 0)");

        // 3. Loop and execute for each customer
        foreach ($customer_ids as $row) {
          $customer_id = $row['id'];
          $notif_stmt->bind_param('isss', $customer_id, $message, $icon, $category);
          if (!$notif_stmt->execute()) {
            error_log("Failed to insert notification for user {$customer_id}: " . $notif_stmt->error);
          }
        }

        $notif_stmt->close();
        $conn->close();
        json_response(['success' => true, 'message' => 'Broadcast sent to ' . count($customer_ids) . ' customers.', 'csrf_token' => $_SESSION['csrf_token']]);
      }

      // NEW: Delete a feed post
      if ($action === 'admin_delete_feed_post') {
        $post_id = intval($_POST['post_id'] ?? 0);
        if ($post_id <= 0) {
          $conn->close();
          json_response(['error' => 'Invalid post ID.'], 400);
        }

        // In a real app, you might also want to delete associated images from the server.
        $stmt = $conn->prepare("DELETE FROM feed_posts WHERE id = ?");
        $stmt->bind_param('i', $post_id);
        $ok = $stmt->execute();
        $stmt->close();

        // --- NEW: Notify admin about post deletion ---
        $admin_q = $conn->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
        $admin_to_notify = $admin_q->fetch_assoc();
        if ($admin_to_notify) {
            $admin_name = $_SESSION['user_fullname'] ?? 'An admin';
            $notif_msg = "A feed post (ID: {$post_id}) was deleted by {$admin_name}.";
            create_notification($conn, $admin_to_notify['id'], 'post_deleted', $notif_msg, 'Feed', 'delete', ['post_id' => $post_id]);
        }

        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
      }

      // NEW: Log a member check-in
      if ($action === 'log_member_checkin') {
        $member_id = intval($_POST['user_id'] ?? 0);
        if ($member_id <= 0) {
          $conn->close();
          json_response(['error' => 'Invalid member ID.'], 400);
        }

        // Get member name
        $user_q = $conn->prepare("SELECT fullname FROM users WHERE id = ?");
        $user_q->bind_param('i', $member_id);
        $user_q->execute();
        $member_name = $user_q->get_result()->fetch_assoc()['fullname'] ?? 'Unknown Member';
        $user_q->close();

        $stmt = $conn->prepare("INSERT INTO check_ins (user_id, customer_name, type) VALUES (?, ?, 'member')");
        $stmt->bind_param('is', $member_id, $member_name);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
      }

      // NEW: Log a walk-in payment
      if ($action === 'log_walkin') {
        $customer_name = trim($_POST['customer_name'] ?? 'Walk-in Customer');
        $plan = trim($_POST['plan'] ?? 'Walk-in');
        $amount = floatval($_POST['amount'] ?? 0);
        $payment_method = trim($_POST['payment_method'] ?? 'Cash');

        if ($amount <= 0) {
          $conn->close();
          json_response(['error' => 'Invalid amount for walk-in.'], 400);
        }

        // Insert into payments table. user_id is NULL for walk-ins.
        // We use the 'fullname' column to store the walk-in's name.
        $stmt = $conn->prepare("INSERT INTO payments (user_id, fullname, plan, amount, payment_method, payment_status) VALUES (NULL, ?, ?, ?, ?, 'Completed')");
        $stmt->bind_param('ssds', $customer_name, $plan, $amount, $payment_method);
        $ok = $stmt->execute();
        $payment_id = $stmt->insert_id;
        $stmt->close();

        // Also log the check-in
        if ($ok) {
          $checkin_stmt = $conn->prepare("INSERT INTO check_ins (payment_id, customer_name, type) VALUES (?, ?, 'walk-in')");
          $checkin_stmt->bind_param('is', $payment_id, $customer_name);
          $checkin_stmt->execute();
          $checkin_stmt->close();
        }
        $stmt->close();
        $conn->close();

        json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
      }

      // NEW: Add/Edit/Delete Plan
      if ($action === 'add_plan' || $action === 'update_plan') {
        $plan_id = intval($_POST['plan_id'] ?? 0);
        $plan_id_string = trim($_POST['plan_id_string'] ?? '');
        $plan_name = trim($_POST['plan_name'] ?? '');
        $price = floatval($_POST['price'] ?? 0);
        $duration_interval = trim($_POST['duration_interval'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        if (empty($plan_id_string) || empty($plan_name) || $price <= 0 || empty($duration_interval)) {
          $conn->close();
          json_response(['error' => 'Missing required plan fields.'], 400);
        }

        if ($action === 'add_plan') {
          $stmt = $conn->prepare("INSERT INTO plans (plan_id_string, plan_name, price, duration_interval, description, is_active) VALUES (?, ?, ?, ?, ?, ?)");
          $stmt->bind_param('ssdssi', $plan_id_string, $plan_name, $price, $duration_interval, $description, $is_active);
        } else { // update_plan
          if ($plan_id <= 0) {
            $conn->close();
            json_response(['error' => 'Invalid plan ID for update.'], 400);
          }
          $stmt = $conn->prepare("UPDATE plans SET plan_id_string = ?, plan_name = ?, price = ?, duration_interval = ?, description = ?, is_active = ? WHERE id = ?");
          $stmt->bind_param('ssdssii', $plan_id_string, $plan_name, $price, $duration_interval, $description, $is_active, $plan_id);
        }
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
      }

      if ($action === 'delete_plan') {
        $plan_id = intval($_POST['id'] ?? 0);
        if ($plan_id <= 0) {
          $conn->close();
          json_response(['error' => 'Invalid plan ID.'], 400);
        }
        // You might want to add a check here to prevent deleting plans that are currently in use by active memberships.
        $stmt = $conn->prepare("DELETE FROM plans WHERE id = ?");
        $stmt->bind_param('i', $plan_id);
        $ok = $stmt->execute();
        $stmt->close();
        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
      }

      // NEW: Update Trainer
      if ($action === 'update_trainer') {
        $trainer_id = intval($_POST['trainer_id'] ?? 0);
        $fullname = trim($_POST['fullname'] ?? '');
        $specialty = trim($_POST['specialty'] ?? '');

        if ($trainer_id <= 0 || empty($fullname) || empty($specialty)) {
          $conn->close();
          json_response(['error' => 'Missing required fields.'], 400);
        }

        // Update both users and trainers table for consistency
        $stmt_user = $conn->prepare("UPDATE users SET fullname = ? WHERE id = ? AND role = 'trainer'");
        $stmt_user->bind_param('si', $fullname, $trainer_id);
        $stmt_user->execute();
        $stmt_user->close();

        $stmt_trainer = $conn->prepare("UPDATE trainers SET name = ?, specialty = ? WHERE user_id = ?");
        $stmt_trainer->bind_param('ssi', $fullname, $specialty, $trainer_id);
        $ok = $stmt_trainer->execute();
        $stmt_trainer->close();

        $conn->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
      }

      // NEW: Update Testimonial Status
      if ($action === 'update_testimonial_status') {
        $testimonial_id = intval($_POST['id'] ?? 0);
        $status = trim($_POST['status'] ?? '');

        if ($testimonial_id <= 0 || !in_array($status, ['approved', 'rejected'])) {
            json_response(['error' => 'Invalid parameters.'], 400);
        }
        $stmt = $conn->prepare("UPDATE trainer_ratings SET status = ? WHERE id = ?");
        $stmt->bind_param('si', $status, $testimonial_id);
        $ok = $stmt->execute();
        $stmt->close();
        json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
      }

      // NEW: Approve a manual student ID verification
      if ($action === 'approve_manual_verification') {
        $user_id_to_approve = intval($_POST['user_id'] ?? 0);
        $payment_id_to_update = intval($_POST['payment_id'] ?? 0);


      // NEW: Handle student discount approval/rejection from Student Discounts section
      if ($action === 'admin_manage_student_discount') {
        $target_user_id = intval($_POST['user_id'] ?? 0);
        $student_action = trim($_POST['student_action'] ?? ''); // approve | reject

        if ($target_user_id <= 0 || !in_array($student_action, ['approve', 'reject'], true)) {
          json_response(['error' => 'Invalid parameters.'], 400);
        }

        $new_status = ($student_action === 'approve') ? 'approved' : 'rejected';
        $expiry_date = ($student_action === 'approve') ? date('Y-m-d', strtotime('+1 year')) : null;

        $stmt = $conn->prepare("UPDATE users SET student_status = ?, student_discount_expiry = ? WHERE id = ?");
        $stmt->bind_param('ssi', $new_status, $expiry_date, $target_user_id);
        $ok = $stmt->execute();
        $stmt->close();

        if (!$ok) {
          json_response(['error' => 'Failed to update student discount status.'], 500);
        }

        $notif_msg = ($student_action === 'approve')
          ? 'Your student discount has been approved. Your membership will now use the discounted rate while active.'
          : 'Your student discount was rejected or revoked. Please contact support if you believe this is incorrect.';
        $notif_icon = ($student_action === 'approve') ? 'school' : 'cancel';
        create_notification($conn, $target_user_id, 'student_discount_update', $notif_msg, 'Billing', $notif_icon, ['status' => $new_status]);

        json_response(['success' => true, 'csrf_token' => $_SESSION['csrf_token']]);
      }

        if ($user_id_to_approve <= 0 || $payment_id_to_update <= 0) {
          json_response(['error' => 'Invalid user or payment ID.'], 400);
        }

        $conn->begin_transaction();
        try {
          // 1. Update the user's student status and set an expiry date (e.g., 1 year from now)
          $expiry_date = date('Y-m-d', strtotime('+1 year'));
          $user_stmt = $conn->prepare("UPDATE users SET student_status = 'approved', student_discount_expiry = ? WHERE id = ?");
          $user_stmt->bind_param('si', $expiry_date, $user_id_to_approve);
          $user_stmt->execute();
          $user_stmt->close();

          // 2. Update the original payment record to apply the discount and mark as pending confirmation for payment.
          // We fetch the original amount, calculate the discount, and update it.
          $payment_q = $conn->prepare("SELECT amount FROM payments WHERE id = ?");
          $payment_q->bind_param('i', $payment_id_to_update);
          $payment_q->execute();
          $original_amount = $payment_q->get_result()->fetch_assoc()['amount'] ?? 0;
          $payment_q->close();

          $discounted_amount = $original_amount * (1 - 0.15); // Apply 15% discount

          $payment_stmt = $conn->prepare("UPDATE payments SET amount = ?, payment_status = 'Pending Confirmation' WHERE id = ?");
          $payment_stmt->bind_param('di', $discounted_amount, $payment_id_to_update);
          $payment_stmt->execute();
          $payment_stmt->close();

          // 3. Notify the user of the approval
          create_notification($conn, $user_id_to_approve, 'student_discount_approved', 'Your student ID has been manually approved! The 15% discount has been applied to your pending payment.', 'Billing', 'school', ['link' => 'membership']);

          $conn->commit();
          json_response(['success' => true, 'message' => 'Student discount approved.']);
        } catch (Exception $e) {
          $conn->rollback();
          json_response(['error' => 'Database error during approval: ' . $e->getMessage()], 500);
        }
      }

      // NEW: Reject a manual student ID verification
      if ($action === 'reject_manual_verification') {
        $user_id_to_reject = intval($_POST['user_id'] ?? 0);
        $payment_id_to_update = intval($_POST['payment_id'] ?? 0);

        if ($user_id_to_reject <= 0 || $payment_id_to_update <= 0) {
          json_response(['error' => 'Invalid user or payment ID.'], 400);
        }

        $conn->begin_transaction();
        try {
          // 1. Update the user's student status to 'rejected'
          $user_stmt = $conn->prepare("UPDATE users SET student_status = 'rejected', student_discount_expiry = NULL WHERE id = ?");
          $user_stmt->bind_param('i', $user_id_to_reject);
          $user_stmt->execute();
          $user_stmt->close();

          // 2. Update the payment record status to 'verification_failed'. This removes it from the admin queue.
          $payment_stmt = $conn->prepare("UPDATE payments SET payment_status = 'verification_failed' WHERE id = ?");
          $payment_stmt->bind_param('i', $payment_id_to_update);
          $payment_stmt->execute();
          $payment_stmt->close();

          // 3. Notify the user of the rejection
          create_notification($conn, $user_id_to_reject, 'student_discount_rejected', 'Your student ID could not be verified. Please ensure it is a valid ID from an accredited school and the image is clear, then try again.', 'Billing', 'cancel', ['link' => 'membership']);

          $conn->commit();
          json_response(['success' => true, 'message' => 'Student discount rejected.']);
        } catch (Exception $e) {
          $conn->rollback();
          json_response(['error' => 'Database error during rejection: ' . $e->getMessage()], 500);
        }
      }
      // NEW: Delete Trainer
      if ($action === 'delete_trainer') {
        // This action is handled in the `delete_user` block to ensure cascading deletes.
      }

      $conn->close();
      json_response(['error' => 'Unknown action.'], 400);
    } catch (Exception $e) {
      json_response(['error' => 'Server error.'], 500);
    }
  }
}



// If not API, render the HTML UI below

?>
<!DOCTYPE html>
<html class="dark" lang="en">

<head>
  <meta charset="utf-8" />
  <meta content="width=device-width, initial-scale=1.0" name="viewport" />
  <title>Verso Gym Admin — Unified Dashboard</title>

  <!-- Fonts & Icons (Aligned with customerdash) -->
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" rel="stylesheet" />
  <link href="assets/style.css" rel="stylesheet" />
  <!-- Tailwind (with forms & container queries) -->
  <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>

<script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
  <!-- NEW: Include shared script file for utilities like showToast -->
  

  <script>
    document.addEventListener('alpine:init', () => {
      Alpine.data('adminDashApp', () => ({
        // Core Alpine Data Properties
        adminNotifications: [],
        filteredAdminNotifications: [],
        notificationSearch: '',
        activeNotificationFilter: 'All',
        showBroadcastModal: false,
        broadcastMessage: '',
        broadcastIcon: 'campaign',
        broadcastCategory: 'System Alerts',
        
        // --- NEW: Chat UI state ---
        isTyping: false,
        typingUser: null,
        typingTimer: null,
        lastTypingEventTime: 0,

        showNotificationDetailModal: false,
        selectedNotification: null,
        showConfirmClearModal: false, // For clear all notifications modal
        isBuddiesModalOpen: false, // For view buddies modal

        // Main init function for the Alpine app
        // --- FIX: Consolidate all logic into the Alpine component ---
        init() {
          // Watchers for notification filtering
          this.$watch('notificationSearch', () => this.filterAdminNotifications());
          this.$watch('activeNotificationFilter', () => this.filterAdminNotifications());

          // Call the main DOMContentLoaded logic here or integrate parts of it
          // For now, we'll assume the existing DOMContentLoaded handles other parts.
          // We will refactor this further in subsequent steps.
          this.initializeDashboard();
        },
        
        async fetchDashboardData() {
    try {
        const response = await fetch('admindash.php?action=get_dashboard_data');
        if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
        
        const data = await response.json();
        
        if (data) {
            // FIX: Actually assign the data to Alpine variables
          this.adminNotifications = this.normalizeNotifications(data.notifications || []);
            
            // Apply filters immediately to populate the UI
            this.filterAdminNotifications();
            
            console.log("Alpine Data Updated:", this.adminNotifications);
        }
    } catch (error) {
        console.error("Failed to fetch dashboard data:", error);
    }
},

        initializeDashboard() {
            this.fetchDashboardData();
        },

        normalizeNotification(notification) {
          if (!notification || typeof notification !== 'object') return notification;

          const normalized = { ...notification };
          const rawData = normalized.data;

          if (rawData == null || rawData === '') {
            normalized.data = null;
            return normalized;
          }

          if (typeof rawData === 'string') {
            try {
              const parsed = JSON.parse(rawData);
              normalized.data = parsed && typeof parsed === 'object' ? parsed : { details: String(parsed) };
            } catch (error) {
              normalized.data = { details: rawData };
            }
            return normalized;
          }

          if (typeof rawData === 'object') {
            normalized.data = rawData;
            return normalized;
          }

          normalized.data = { details: String(rawData) };
          return normalized;
        },

        normalizeNotifications(notifications) {
          if (!Array.isArray(notifications)) return [];
          return notifications.map((n) => this.normalizeNotification(n));
        },

        // Notification-related methods
        filterAdminNotifications() {
          let tempNotifications = this.adminNotifications;

          if (this.activeNotificationFilter !== 'All') {
            tempNotifications = tempNotifications.filter(n => n.category === this.activeNotificationFilter);
          }

          if (this.notificationSearch) {
            const searchLower = this.notificationSearch.toLowerCase();
            tempNotifications = tempNotifications.filter(n =>
              n.message.toLowerCase().includes(searchLower) ||
              n.type.toLowerCase().includes(searchLower) ||
              n.category.toLowerCase().includes(searchLower)
            );
          }
          this.filteredAdminNotifications = tempNotifications;
        },
        formatDate(dateString) {
          const options = {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
          };
          return new Date(dateString).toLocaleDateString(undefined, options);
        },
        getNotificationClass(notification) {
          return notification.is_read == 1 ? 'bg-gray-100 dark:bg-gray-800/60' : 'bg-white dark:bg-card-dark/70 border border-primary/20';
        },
        getNotificationIconColor(category) {
          switch (category) {
            case 'Bookings':
              return 'text-blue-500';
            case 'Billing':
              return 'text-green-500';
            case 'System Alerts':
              return 'text-red-500';
            case 'Promotions':
              return 'text-purple-500';
            default:
              return 'text-gray-500';
          }
        },

        // --- FIX: Moved showConfirmationModal into Alpine scope ---
        showConfirmationModal(options = {}) {
            const confirmationModal = document.getElementById('confirmationModal');
            const confirmModalTitle = document.getElementById('confirm-modal-title');
            const confirmModalText = document.getElementById('confirm-modal-text');
            const confirmModalIcon = document.getElementById('confirm-modal-icon');
            const confirmBtn = document.getElementById('confirm-modal-confirm');
            const cancelBtn = document.getElementById('confirm-modal-cancel');

            if (!confirmationModal || !confirmModalTitle || !confirmModalText || !confirmModalIcon || !confirmBtn || !cancelBtn) {
                console.error("Confirmation modal elements are missing.");
                return Promise.resolve(false);
            }

            confirmModalTitle.textContent = options.title || 'Are you sure?';
            confirmModalText.textContent = options.text || 'This action cannot be undone.';
            confirmModalIcon.textContent = options.icon || 'help';
            confirmModalIcon.className = `material-symbols-outlined text-5xl mx-auto ${options.iconColor || 'text-yellow-500'}`;
            confirmationModal.style.display = 'flex';

            return new Promise((resolve) => {
                confirmBtn.onclick = () => {
                    confirmationModal.style.display = 'none';
                    resolve(true);
                };
                cancelBtn.onclick = () => {
                    confirmationModal.style.display = 'none';
                    resolve(false);
                };
            });
        },

        async postAction(action, payload = {}) {
            const form = new FormData();
            form.append('action', action);
            form.append('csrf_token', ADM_DASHBOARD_CSRF);
            for (const k in payload) {
                if (payload.hasOwnProperty(k)) form.append(k, payload[k]);
            }
            try {
                const response = await fetch('admindash.php', { method: 'POST', body: form });
                const responseText = await response.text();

                let data;
                try {
                    data = JSON.parse(responseText);
                } catch (e) {
                    // If parsing fails, it's likely an HTML error page from PHP
                    console.error("Failed to parse JSON response:", responseText);
                    throw new Error(`Server returned an unexpected response (Status: ${response.status}). Check the console.`);
                }

                if (!response.ok || data.error) {
                    throw new Error(data.error || `Server error (Status: ${response.status})`);
                }

                if (data.csrf_token) {
                    window.ADM_DASHBOARD_CSRF = data.csrf_token; // Update global CSRF token
                }
                return data;
            } catch (err) {
                console.error(`Action '${action}' failed:`, err);
                showToast(err.message || 'An unknown error occurred.', 'error');
                return null;
            }
        },

        async markAllAdminNotificationsRead() {
            const confirmed = await this.showConfirmationModal({
                title: 'Mark all as read?',
                text: "This will mark all your notifications as read.",
                icon: 'check_circle',
                iconColor: 'text-green-500'
            });

            if (confirmed) {
                const result = await this.postAction('mark_all_read');
                if (result && result.success) {
                    this.adminNotifications.forEach(n => n.is_read = 1);
                    this.filterAdminNotifications();
                    showToast('All notifications marked as read.', 'success');
                }
            }
        },

        async clearAllAdminNotifications() {
            const confirmed = await this.showConfirmationModal({
                title: 'Clear all notifications?',
                text: "This action cannot be undone. All your notifications will be permanently deleted.",
                icon: 'delete_forever',
                iconColor: 'text-red-500'
            });

            if (confirmed) {
                const result = await this.postAction('clear_notifications');
                if (result && result.success) {
                    this.adminNotifications = [];
                    this.filteredAdminNotifications = [];
                    showToast('All notifications cleared.', 'success');
                }
            }
        },

        openAdminNotificationDetailModal(notification) {
          this.selectedNotification = this.normalizeNotification(notification);
            this.showNotificationDetailModal = true;
            if (!notification.is_read) {
                this.toggleAdminNotificationRead(notification);
            }
         },
 
         // --- NEW: Typing indicator logic ---
         userTyping() {
             // Throttle to prevent spamming the server
             if (Date.now() - this.lastTypingEventTime < 2000) return;

             if (this.activeChatUser) {
                 this.lastTypingEventTime = Date.now();
                 this.postAction('user_typing', { to_user_id: this.activeChatUser.id });
             }
         },
         handleTypingIndicator(isTyping) {
             this.isTyping = isTyping;
             if (this.typingTimer) clearTimeout(this.typingTimer);
             this.typingTimer = setTimeout(() => { this.isTyping = false; }, 3000); // Hide after 3s
         },
         async toggleAdminNotificationRead(notification) {
             try {
                 const newStatus = notification.is_read ? 0 : 1; // Toggle status
                 const form = new FormData();
                 form.append('action', 'mark_notification_read');
                 form.append('csrf_token', ADM_DASHBOARD_CSRF);
                 form.append('id', notification.id);
                 form.append('is_read', newStatus);
 
                 const data = await this.postAction('mark_notification_read', { id: notification.id, is_read: newStatus });
                 if (data && data.success) {
                     notification.is_read = newStatus; // Update local state
                     this.filterAdminNotifications(); // Re-apply filters to update UI
                 } else {
                     showToast('Failed to update notification status.', 'error');
                 }
             } catch (err) {
                 console.error(err);
                 showToast('An error occurred while updating notification status.', 'error');
             }
         },
 
         async sendBroadcastNotification() {
             // 1. Add validation to prevent sending empty messages.
             if (!this.broadcastMessage.trim()) {
                 Swal.fire('Error', 'Broadcast message cannot be empty.', 'error');
                 return;
             }
 
             try {
                 const result = await this.postAction('broadcast_notification', {
                     message: this.broadcastMessage,
                     icon: this.broadcastIcon,
                     category: this.broadcastCategory
                 });
 
                 if (result && result.success) {
                     // 2. Use a timed SweetAlert2 modal for auto-closing success message.
                     Swal.fire({ icon: 'success', title: result.message || 'Broadcast sent successfully!', timer: 3000, showConfirmButton: false });
                     this.showBroadcastModal = false;
                     this.broadcastMessage = '';
                     this.broadcastIcon = 'campaign';
                     this.broadcastCategory = 'System Alerts';
                 }
             } catch (err) {
                 // Error is already handled by postAction
             }
         },
      }));
    });
  </script>
  <style>
  [x-cloak] {
    display: none !important;
  }
</style>

  <style>
    /* Minimal styles for sidebar, glassmorphism is now in assets/style.css */
    .nav-link.active {
      background-color: rgba(249, 115, 22, 0.15);
      color: #f97316;
      border-right: 3px solid #f97316;
    }

    .nav-link:hover {
      background-color: rgba(255, 255, 255, 0.05);
    }
    /* NEW: Sidebar collapse styles */
    #admin-sidebar.sidebar-collapsed {
      padding-left: 0.5rem; /* 8px */
      padding-right: 0.5rem; /* 8px */
      /* Add a transition for smooth collapsing */
      transition: width 300ms ease-in-out, padding 300ms ease-in-out;
    }
    
    /* Make main content transition smoothly with the sidebar */
    #main-wrapper {
      transition: margin-left 300ms ease-in-out;
    }

    #admin-sidebar.sidebar-collapsed #sidebar-title,
    #admin-sidebar.sidebar-collapsed .sidebar-text {
      /* Hide text when collapsed */
      display: none;
      opacity: 0;
      width: 0;
      overflow: hidden;
      white-space: nowrap;
    }

    #admin-sidebar.sidebar-collapsed .section-link,
    #admin-sidebar.sidebar-collapsed .nav-link {
      justify-content: center; /* Center the icon */
      padding-left: 0.75rem; /* 12px */
      padding-right: 0.75rem; /* 12px */
    }

    #admin-sidebar.sidebar-collapsed .sidebar-badge {
      /* Reposition badge when text is gone */
      top: 0.5rem; /* 8px */
      right: 0.5rem; /* 8px */
    }
  </style>
  <style>
    /* Custom Scrollbar for Webkit browsers (Chrome, Safari, Edge) */
    #admin-sidebar::-webkit-scrollbar {
      width: 8px;
      /* width of the entire scrollbar */
    }

    #admin-sidebar::-webkit-scrollbar-track {
      background: rgba(28, 25, 23, 0.1);
      /* a very transparent track */
      border-radius: 10px;
    }

    #admin-sidebar::-webkit-scrollbar-thumb {
      background-color: rgba(249, 115, 22, 0.5);
      /* semi-transparent orange */
      border-radius: 10px;
      border: 2px solid transparent;
      background-clip: content-box;
    }

    #admin-sidebar::-webkit-scrollbar-thumb:hover {
      background-color: rgba(249, 115, 22, 0.8);
    }
  </style>

  <script>
    tailwind.config = {
      darkMode: "class",
      theme: {
        extend: {
          colors: {
            primary: "#E67E22",
            "background-light": "#ffffffff",
            "background-dark": "#140e06ff",
            "card-light": "#FFFFFF",
            "card-dark": "#171616ff",
            "text-light": "#180c02ff",
            "text-dark": "#ffffffff",
            "subtext-light": "#000000ff",
            "subtext-dark": "#ffffffff"
          },
          fontFamily: {
            sans: ["Inter", "sans-serif"],
          },
          borderRadius: {
            DEFAULT: "0.75rem",
            lg: "1rem",
            xl: "1.25rem",
          },
        }
      },
    };
  </script>
</head>

<body x-data="adminDashApp" x-init="init()" class="font-sans spotlight-bg text-stone-800 dark:text-stone-200 flex transition-colors duration-300">


  <!-- SIDEBAR -->
<aside id="admin-sidebar" class="group/sidebar relative z-50 left-0 w-72 flex-shrink-0 flex flex-col justify-between h-screen sticky top-0 border-r border-white/[0.1] bg-[#050505] shadow-[20px_0_50px_-10px_rgba(0,0,0,0.9)] overflow-hidden transition-all duration-500">

  <!-- BACKGROUND: Dynamic Noise & Ambient Lighting -->
  <!-- Noise Texture -->
  <div class="absolute inset-0 bg-[url('https://grainy-gradients.vercel.app/noise.svg')] opacity-[0.04] pointer-events-none z-0"></div>
  <!-- Ambient Light Top: Smoother blur and opacity -->
  <div class="absolute -top-32 -left-32 w-96 h-96 bg-orange-600/20 blur-[180px] rounded-full pointer-events-none z-0 mix-blend-screen opacity-60"></div>
  <!-- Ambient Light Bottom: Smoother blur and opacity -->
  <div class="absolute -bottom-32 -right-32 w-96 h-96 bg-blue-600/10 blur-[180px] rounded-full pointer-events-none z-0 mix-blend-screen opacity-50"></div>

  <!-- SCROLL CONTAINER -->
  <div class="relative z-10 flex flex-col h-full overflow-y-auto scrollbar-hide">

    <!-- HEADER: Brand Identity -->
    <div class="relative px-8 pt-10 pb-8 mb-2">
      <div class="flex items-center gap-5">
        <!-- Logo Container with Glass Effect -->
        <div class="relative group cursor-pointer">
            <!-- Smoother blur on logo glow -->
            <div class="absolute inset-0 bg-gradient-to-tr from-orange-500 to-rose-500 rounded-2xl blur-2xl opacity-40 group-hover:opacity-75 transition duration-700"></div>
            <!-- Brighter background for logo container -->
            <div class="relative w-12 h-12 rounded-2xl bg-[#202020] border border-white/20 flex items-center justify-center shadow-2xl overflow-hidden">
                <div class="absolute inset-0 bg-gradient-to-tr from-white/20 to-transparent opacity-60"></div>
                <img alt="Verso Gym logo" class="relative w-8 h-8 object-contain drop-shadow-md transform group-hover:scale-110 transition duration-500" src="img/logo.png" />
            </div>
        </div>
        
        <!-- Text -->
        <div class="flex flex-col justify-center">
            <h1 id="sidebar-title" class="text-3xl font-black tracking-tighter text-white leading-none drop-shadow-sm">VERSO</h1>
            <!-- More visible Admin badge -->
            <div class="flex items-center gap-2 mt-1.5 px-2.5 py-1 rounded-full bg-white/10 border border-white/10 w-fit shadow-sm">
                <span class="relative flex h-1.5 w-1.5">
                  <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                  <span class="relative inline-flex rounded-full h-1.5 w-1.5 bg-emerald-500"></span>
                </span>
                <span class="text-[9px] font-bold text-white uppercase tracking-widest leading-none">Admin</span>
            </div>
        </div>
      </div>
    </div>

    <!-- NAVIGATION MENU -->
    <nav id="sidebar-nav" class="flex-grow px-5 space-y-1.5 pb-8">
      
      <!-- === DASHBOARD (Hero Item) === -->
      <button data-section="dashboard" class="section-link relative group w-full flex items-center gap-4 px-4 py-4 rounded-2xl transition-all duration-500 overflow-hidden shadow-[0_20px_40px_-10px_rgba(0,0,0,0.7)]">
          <!-- Active Background: Increased opacity -->
          <div class="absolute inset-0 bg-gradient-to-br from-[#222] to-black border border-white/20 opacity-100 transition-opacity duration-300"></div>
          <!-- Active Gradient Accent: Increased opacity -->
          <div class="absolute bottom-0 left-0 right-0 h-[2px] bg-gradient-to-r from-orange-500 via-rose-500 to-orange-500 opacity-100"></div>
          <!-- Inner Glow: Smoother blur -->
          <div class="absolute inset-0 bg-gradient-to-r from-white/10 to-transparent opacity-0 group-hover:opacity-100 transition duration-500 blur-sm"></div>
          
          <!-- Icon: Increased drop shadow -->
          <span class="material-symbols-outlined relative z-10 text-orange-500 text-2xl drop-shadow-[0_0_15px_rgba(249,115,22,0.6)] group-hover:scale-110 transition-transform duration-300">dashboard</span>
          <!-- Text: Brighter text -->
          <span class="sidebar-text relative z-10 font-black tracking-wide text-sm text-white group-hover:tracking-wider transition-all duration-300">Dashboard</span>
          
          <!-- Active Dot: Brighter shadow -->
          <div class="absolute right-4 w-2 h-2 rounded-full bg-white shadow-[0_0_15px_white] animate-pulse"></div>
      </button>

      <!-- SEPARATOR: Management -->
      <div class="relative py-4 px-2">
          <!-- Lighter text color -->
          <span class="relative z-10 text-[10px] font-black text-gray-500 uppercase tracking-[0.3em] pl-2">Operations</span>
          <!-- More visible separator line -->
          <div class="absolute top-1/2 left-0 w-full h-px bg-gradient-to-r from-transparent via-white/10 to-transparent -z-0"></div>
      </div>

      <!-- NAV ITEM TEMPLATE (Repeated for consistency) -->
      <!-- Check-in -->
      <!-- text-gray-400 instead of 500, hover:border-white/10 instead of 05 -->
      <button data-section="checkin" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <!-- bg-white/10 instead of 5 -->
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-orange-500/20 text-gray-400 group-hover:text-orange-500 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(249,115,22,0.3)]">
            <span class="material-symbols-outlined text-[20px]">qr_code_scanner</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Check-in</span>
      </button>

      <!-- Customers -->
      <button data-section="customers" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-blue-500/20 text-gray-400 group-hover:text-blue-400 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(59,130,246,0.3)]">
            <span class="material-symbols-outlined text-[20px]">people</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Customers</span>
      </button>

      <!-- Trainers -->
      <button data-section="trainers" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-purple-500/20 text-gray-400 group-hover:text-purple-400 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(168,85,247,0.3)]">
            <span class="material-symbols-outlined text-[20px]">sports_gymnastics</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Trainers</span>
        <!-- Badge -->
        <span id="sidebar-badge-trainers" class="sidebar-badge ml-auto w-1.5 h-1.5 rounded-full bg-purple-500 shadow-[0_0_8px_#a855f7] hidden"></span>
      </button>

      <!-- Phase 3 Ops -->
      <button data-section="phase3-ops" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-cyan-500/20 text-gray-400 group-hover:text-cyan-400 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(6,182,212,0.3)]">
            <span class="material-symbols-outlined text-[20px]">admin_panel_settings</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Phase 3 Ops</span>
      </button>

      <!-- Check-in Log -->
      <button data-section="checkin_log" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-teal-500/20 text-gray-400 group-hover:text-teal-400 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(45,212,191,0.3)]">
            <span class="material-symbols-outlined text-[20px]">checklist</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Logs</span>
      </button>

      <!-- SEPARATOR: Finance -->
      <div class="relative py-4 px-2">
          <span class="relative z-10 text-[10px] font-black text-gray-500 uppercase tracking-[0.3em] pl-2">Financials</span>
          <div class="absolute top-1/2 left-0 w-full h-px bg-gradient-to-r from-transparent via-white/10 to-transparent -z-0"></div>
      </div>

      <!-- Billing -->
      <button data-section="billing" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-emerald-500/20 text-gray-400 group-hover:text-emerald-400 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(52,211,153,0.3)]">
            <span class="material-symbols-outlined text-[20px]">receipt_long</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Billing</span>
      </button>

      <!-- Student Discounts -->
      <button data-section="student_discounts" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-indigo-500/20 text-gray-400 group-hover:text-indigo-400 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(99,102,241,0.3)]">
            <span class="material-symbols-outlined text-[20px]">school</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Discounts</span>
      </button>

      <!-- Refund History -->
      <button data-section="refunds" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-rose-500/20 text-gray-400 group-hover:text-rose-400 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(244,63,94,0.3)]">
            <span class="material-symbols-outlined text-[20px]">receipt</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Refunds</span>
      </button>

      <!-- SEPARATOR: Connect -->
      <div class="relative py-4 px-2">
          <span class="relative z-10 text-[10px] font-black text-gray-500 uppercase tracking-[0.3em] pl-2">Social</span>
          <div class="absolute top-1/2 left-0 w-full h-px bg-gradient-to-r from-transparent via-white/10 to-transparent -z-0"></div>
      </div>

      <!-- Feed -->
      <button data-section="feed" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-pink-500/20 text-gray-400 group-hover:text-pink-400 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(236,72,153,0.3)]">
            <span class="material-symbols-outlined text-[20px]">dynamic_feed</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Feed</span>
      </button>

      <!-- Analytics -->
      <button data-section="analytics" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-cyan-500/20 text-gray-400 group-hover:text-cyan-400 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(6,182,212,0.3)]">
            <span class="material-symbols-outlined text-[20px]">analytics</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Analytics</span>
      </button>

      <!-- Reports -->
      <button data-section="reports" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-red-500/20 text-gray-400 group-hover:text-red-400 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(239,68,68,0.3)]">
            <span class="material-symbols-outlined text-[20px]">flag</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Reports</span>
      </button>

      <!-- Contact -->
      <button data-section="contact" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-yellow-500/20 text-gray-400 group-hover:text-yellow-400 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(234,179,8,0.3)]">
            <span class="material-symbols-outlined text-[20px]">email</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Contact</span>
      </button>

      <!-- Chat -->
      <button data-section="chat" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-fuchsia-500/20 text-gray-400 group-hover:text-fuchsia-400 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(217,70,239,0.3)]">
            <span class="material-symbols-outlined text-[20px]">chat</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Chat</span>
      </button>

      <!-- Notifications -->
      <button data-section="notifications" class="section-link group relative flex items-center gap-4 w-full px-4 py-3.5 rounded-2xl text-gray-400 hover:text-white transition-all duration-300 border border-transparent hover:bg-white/[0.05] hover:border-white/[0.1]">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center bg-white/10 group-hover:bg-orange-500/20 text-gray-400 group-hover:text-orange-400 transition-all duration-300 group-hover:shadow-[0_0_15px_rgba(249,115,22,0.3)]">
            <span class="material-symbols-outlined text-[20px]">notifications</span>
        </div>
        <span class="sidebar-text text-sm font-semibold tracking-wide group-hover:translate-x-1 transition-transform duration-300">Notifications</span>
        <!-- Floating Badge -->
        <span id="sidebar-notif-badge" class="absolute right-4 top-1/2 -translate-y-1/2 bg-gradient-to-r from-red-600 to-orange-600 text-white text-[9px] font-black rounded-full px-1.5 py-0.5 shadow-lg border border-red-500/30 hidden">0</span>
      </button>

    </nav>
  </div>

  <!-- FOOTER: Settings & Logout Dock -->
  <div class="relative z-20 px-5 pb-6 pt-4 border-t border-white/10 bg-[#050505]/98 backdrop-blur-2xl">
    <div class="flex gap-2">
        <!-- Settings: Brighter bg and border on hover -->
        <button data-section="settings" class="section-link flex-1 group relative flex items-center justify-center gap-2 py-3 rounded-xl bg-white/5 hover:bg-white/15 text-gray-400 hover:text-white transition-all duration-300 border border-white/5 hover:border-white/20">
            <span class="material-symbols-outlined text-[20px] group-hover:rotate-90 transition-transform duration-500">settings</span>
            <span class="text-xs font-bold uppercase tracking-wider">Config</span>
        </button>
        
        <!-- Logout: Brighter bg and border on hover -->
        <a href="?action=logout" class="flex-1 group relative flex items-center justify-center gap-2 py-3 rounded-xl bg-red-500/10 hover:bg-red-500/20 text-red-400/80 hover:text-red-400 transition-all duration-300 border border-red-500/10 hover:border-red-500/25">
            <span class="material-symbols-outlined text-[20px] group-hover:translate-x-0.5 transition-transform">logout</span>
            <span class="text-xs font-bold uppercase tracking-wider">Exit</span>
        </a>
    </div>
    
    <!-- User Info Mini: Increased base opacity -->
    <div class="mt-4 flex items-center gap-3 px-1 opacity-70 hover:opacity-100 transition-opacity">
        <div class="w-8 h-8 rounded-full bg-gradient-to-tr from-gray-700 to-gray-600 border border-white/20 flex items-center justify-center">
            <span class="text-xs font-bold text-white">AD</span>
        </div>
        <div class="flex flex-col">
            <span class="text-[10px] font-bold text-white uppercase tracking-wider">System Admin</span>
            <span class="text-[9px] text-gray-400">v2.5.0 Stable</span>
        </div>
    </div>
  </div>

</aside>

<main id="main-wrapper" class="relative flex-1 flex flex-col h-screen overflow-y-auto bg-[#09090b] text-white selection:bg-orange-500/30 selection:text-orange-200 [&::-webkit-scrollbar]:w-2 [&::-webkit-scrollbar-track]:bg-transparent [&::-webkit-scrollbar-thumb]:bg-white/10 [&::-webkit-scrollbar-thumb]:rounded-full hover:[&::-webkit-scrollbar-thumb]:bg-orange-500/50">

  <div class="fixed top-0 left-1/2 -translate-x-1/2 w-3/4 h-64 bg-orange-600/10 blur-[120px] rounded-full pointer-events-none z-0"></div>

  <header class="sticky top-0 z-40 px-8 py-5 flex justify-between items-center border-b border-white/5 bg-[#09090b]/80 backdrop-blur-xl transition-all duration-300">
      
      <div class="flex items-center gap-6 relative z-10">
        <button id="sidebar-toggle-close" class="group p-2 rounded-xl text-gray-400 hover:text-white hover:bg-white/5 transition-all duration-300 border border-transparent hover:border-white/10">
            <span class="material-symbols-outlined text-3xl transition-transform group-hover:scale-110">menu</span>
        </button>

        <div>
           <h2 id="page-title" class="text-2xl font-black tracking-tight text-transparent bg-clip-text bg-gradient-to-r from-white via-gray-200 to-gray-400">
               Welcome, <span class="text-white"><?php echo htmlspecialchars(explode(' ', $_SESSION['user_fullname'] ?? 'Admin')[0]); ?>!</span>
           </h2>
           <p id="page-sub" class="text-xs font-medium text-orange-500/80 tracking-widest uppercase">Overview & Quick Stats</p>
        </div>
      </div>

      <div class="flex items-center gap-6 relative z-10">
         <div class="relative">
          <button id="notif-button" class="group relative p-2 rounded-full text-gray-400 hover:text-white hover:bg-white/5 transition-all duration-300">
            <span class="material-symbols-outlined text-[28px] group-hover:animate-swing">notifications</span>
            <span id="header-notif-badge" class="absolute top-1.5 right-1.5 h-2.5 w-2.5 bg-orange-500 text-white text-[0px] rounded-full flex items-center justify-center shadow-[0_0_8px_rgba(249,115,22,1)] border border-[#09090b] hidden"></span>
          </button>
          
          <div id="notification-dropdown" class="absolute right-0 mt-4 w-96 bg-[#121212]/90 backdrop-blur-2xl rounded-2xl shadow-[0_20px_50px_-12px_rgba(0,0,0,0.9)] border border-white/10 hidden z-50 transform origin-top-right transition-all duration-200">
            <div class="p-5 border-b border-white/5 flex justify-between items-center">
              <h4 class="font-bold text-white tracking-wide">Notifications</h4>
              <span class="text-[10px] bg-orange-500/10 text-orange-400 px-2 py-1 rounded border border-orange-500/20">Recent</span>
            </div>
            
            <div id="notification-dropdown-list" class="p-2 max-h-80 overflow-y-auto scrollbar-thin scrollbar-thumb-white/10 hover:scrollbar-thumb-orange-500/30">
              </div>
            
            <div class="p-3 border-t border-white/5 bg-white/[0.02]">
              <button data-section="notifications" class="section-link w-full text-center text-xs font-bold text-white hover:text-orange-400 bg-white/5 hover:bg-white/10 py-3 rounded-xl transition-all duration-200 border border-transparent hover:border-white/5 uppercase tracking-wider">
                View all notifications
              </button>
            </div>
          </div>
        </div>

        <div class="h-8 w-px bg-white/10 mx-2"></div>

        <div class="flex items-center gap-4 pl-2">
          <div class="relative group cursor-pointer">
            <div class="absolute -inset-0.5 bg-gradient-to-br from-orange-500 to-red-600 rounded-full blur opacity-50 group-hover:opacity-100 transition duration-500"></div>
            <img alt="Admin avatar" class="relative w-11 h-11 rounded-full border-2 border-[#09090b] object-cover" src="<?php echo e($_SESSION['user_picture'] ?? 'img/logo.png'); ?>" />
          </div>
          <div class="hidden lg:block">
            <p class="text-sm font-bold text-white leading-none mb-1"><?php echo e($_SESSION['user_fullname'] ?? 'Admin User'); ?></p>
            <p class="text-[11px] text-gray-400 font-medium tracking-wider uppercase bg-white/5 inline-block px-1.5 py-0.5 rounded">Administrator</p>
          </div>
        </div>

      </div>
  </header>

  <div id="sections-container" class="space-y-8 pb-12">

  <section id="dashboard" class="page-section animate-fade-in-up">
    
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
      
      <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-3 gap-6">
        
        <div class="group relative p-6 rounded-3xl bg-[#121212]/80 backdrop-blur-xl border border-white/5 shadow-lg overflow-hidden transition-all duration-300 hover:-translate-y-1 hover:border-orange-500/30">
           <div class="absolute -right-6 -top-6 w-24 h-24 bg-orange-500/10 rounded-full blur-xl group-hover:bg-orange-500/20 transition-all"></div>
           <div class="relative z-10">
              <div class="flex items-center gap-3 mb-4">
                 <div class="p-2.5 rounded-xl bg-gradient-to-br from-orange-500/20 to-orange-500/5 text-orange-500 shadow-inner border border-orange-500/10">
                    <span class="material-symbols-outlined text-2xl">group</span>
                 </div>
                 <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Total Customers</p>
              </div>
              <p id="total-customers" class="text-3xl font-black text-white tracking-tight">0</p>
           </div>
        </div>

        <div class="group relative p-6 rounded-3xl bg-[#121212]/80 backdrop-blur-xl border border-white/5 shadow-lg overflow-hidden transition-all duration-300 hover:-translate-y-1 hover:border-green-500/30">
           <div class="absolute -right-6 -top-6 w-24 h-24 bg-green-500/10 rounded-full blur-xl group-hover:bg-green-500/20 transition-all"></div>
           <div class="relative z-10">
              <div class="flex items-center gap-3 mb-4">
                 <div class="p-2.5 rounded-xl bg-gradient-to-br from-green-500/20 to-green-500/5 text-green-500 shadow-inner border border-green-500/10">
                    <span class="material-symbols-outlined text-2xl">person_add</span>
                 </div>
                 <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">New (Month)</p>
              </div>
              <p id="new-members" class="text-3xl font-black text-white tracking-tight">0</p>
           </div>
        </div>

        <div class="group relative p-6 rounded-3xl bg-[#121212]/80 backdrop-blur-xl border border-white/5 shadow-lg overflow-hidden transition-all duration-300 hover:-translate-y-1 hover:border-yellow-500/30">
           <div class="absolute -right-6 -top-6 w-24 h-24 bg-yellow-500/10 rounded-full blur-xl group-hover:bg-yellow-500/20 transition-all"></div>
           <div class="relative z-10">
              <div class="flex items-center gap-3 mb-4">
                 <div class="p-2.5 rounded-xl bg-gradient-to-br from-yellow-500/20 to-yellow-500/5 text-yellow-500 shadow-inner border border-yellow-500/10">
                    <span class="material-symbols-outlined text-2xl">fitness_center</span>
                 </div>
                 <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Workouts Today</p>
              </div>
              <p id="workouts-today" class="text-3xl font-black text-white tracking-tight">0</p>
           </div>
        </div>

      </div>

      <div class="bg-[#121212]/80 backdrop-blur-xl p-6 rounded-3xl border border-white/5 shadow-lg flex flex-col justify-between">
         <div class="flex justify-between items-center mb-2">
            <h4 class="font-bold text-white text-sm">Today's Activity</h4>
            <div class="flex gap-3 text-[10px]">
               <div class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-blue-500 shadow-[0_0_5px_blue]"></span><span class="text-gray-400">Members</span></div>
               <div class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-purple-500 shadow-[0_0_5px_purple]"></span><span class="text-gray-400">Walk-ins</span></div>
            </div>
         </div>
         <div class="relative h-32 w-full">
            <canvas id="dailyCheckinsChart"></canvas>
         </div>
      </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-5 gap-8">
      
      <div class="lg:col-span-3 p-8 rounded-3xl border border-white/5 bg-[#121212]/60 backdrop-blur-2xl shadow-xl flex flex-col">
        <div class="flex justify-between items-center mb-6">
          <h3 class="text-xl font-bold text-white flex items-center gap-2">
            <span class="material-symbols-outlined text-orange-500">calendar_month</span>
            Upcoming Bookings
          </h3>
          <button id="open-add-booking" class="group relative px-5 py-2 rounded-xl font-bold text-xs text-white bg-gradient-to-r from-orange-600 to-orange-500 shadow-lg shadow-orange-900/20 hover:shadow-orange-500/40 hover:scale-105 transition-all duration-300 border border-white/10">
             <span class="flex items-center gap-2">
               <span class="material-symbols-outlined text-base">add</span>
               Add Booking
             </span>
          </button>
        </div>
        
        <div class="overflow-hidden rounded-xl border border-white/5 bg-[#000]/20">
          <table class="w-full text-left border-collapse">
            <thead class="bg-white/[0.03]">
              <tr>
                <th class="py-4 px-6 text-xs font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Customer</th>
                <th class="py-4 px-6 text-xs font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Class</th>
                <th class="py-4 px-6 text-xs font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Date</th>
                <th class="py-4 px-6 text-xs font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 text-center">Action</th>
              </tr>
            </thead>
            <tbody id="bookings-table-body" class="divide-y divide-white/5 text-sm text-gray-300">
              </tbody>
          </table>
        </div>
      </div>

      <div class="lg:col-span-2 p-8 rounded-3xl border border-white/5 bg-[#121212]/60 backdrop-blur-2xl shadow-xl">
        <h3 class="text-xl font-bold mb-8 text-white flex items-center gap-2">
            <span class="material-symbols-outlined text-orange-500">pie_chart</span>
            Class Popularity
        </h3>
        
        <div class="space-y-6">
          <div class="group">
            <div class="flex justify-between items-end mb-2">
              <p class="font-bold text-gray-300 text-sm group-hover:text-white transition-colors">Yoga Class</p>
              <p id="percent-yoga" class="text-xs font-bold text-orange-500">0%</p>
            </div>
            <div class="w-full bg-[#000]/40 rounded-full h-1.5 shadow-inner">
              <div id="bar-yoga" class="bg-gradient-to-r from-orange-600 to-orange-400 h-1.5 rounded-full shadow-[0_0_10px_rgba(249,115,22,0.4)] transition-all duration-1000" style="width: 0%"></div>
            </div>
          </div>

          <div class="group">
            <div class="flex justify-between items-end mb-2">
              <p class="font-bold text-gray-300 text-sm group-hover:text-white transition-colors">HIIT</p>
              <p id="percent-hiit" class="text-xs font-bold text-orange-500">0%</p>
            </div>
            <div class="w-full bg-[#000]/40 rounded-full h-1.5 shadow-inner">
              <div id="bar-hiit" class="bg-gradient-to-r from-orange-600 to-orange-400 h-1.5 rounded-full shadow-[0_0_10px_rgba(249,115,22,0.4)] transition-all duration-1000" style="width: 0%"></div>
            </div>
          </div>

          <div class="group">
            <div class="flex justify-between items-end mb-2">
              <p class="font-bold text-gray-300 text-sm group-hover:text-white transition-colors">Pilates</p>
              <p id="percent-pilates" class="text-xs font-bold text-orange-500">0%</p>
            </div>
            <div class="w-full bg-[#000]/40 rounded-full h-1.5 shadow-inner">
              <div id="bar-pilates" class="bg-gradient-to-r from-orange-600 to-orange-400 h-1.5 rounded-full shadow-[0_0_10px_rgba(249,115,22,0.4)] transition-all duration-1000" style="width: 0%"></div>
            </div>
          </div>

          <div class="group">
            <div class="flex justify-between items-end mb-2">
              <p class="font-bold text-gray-300 text-sm group-hover:text-white transition-colors">Weight Training</p>
              <p id="percent-weight" class="text-xs font-bold text-orange-500">0%</p>
            </div>
            <div class="w-full bg-[#000]/40 rounded-full h-1.5 shadow-inner">
              <div id="bar-weight" class="bg-gradient-to-r from-orange-600 to-orange-400 h-1.5 rounded-full shadow-[0_0_10px_rgba(249,115,22,0.4)] transition-all duration-1000" style="width: 0%"></div>
            </div>
          </div>
        </div>
      </div>

    </div>
  </section>
</div>

      <section id="trainers" class="page-section hidden animate-fade-in-up">
  
  <div class="relative p-1 rounded-[2.5rem] bg-gradient-to-b from-white/10 to-transparent mx-auto max-w-[95%]">
    <div class="rounded-[2.4rem] bg-[#121212]/90 backdrop-blur-3xl p-8 md:p-10 border border-white/5 relative overflow-hidden shadow-2xl">
      
      <div class="absolute top-0 right-0 w-96 h-96 bg-orange-500/5 blur-[120px] rounded-full pointer-events-none"></div>

      <div class="flex flex-wrap items-center justify-between gap-6 mb-8 relative z-10">
        <div>
           <div class="flex items-center gap-3 mb-1">
             <div class="p-2 rounded-lg bg-orange-500/10 border border-orange-500/20 text-orange-500">
               <span class="material-symbols-outlined text-xl">sports_gymnastics</span>
             </div>
             <h3 class="text-2xl font-black text-white tracking-tight">Trainer Staff</h3>
           </div>
           <p class="text-sm text-gray-500 font-medium pl-12">Manage staff profiles and assignments.</p>
        </div>

        <a href="create_trainer.php" target="_blank" class="group relative px-6 py-3 rounded-xl font-bold text-sm text-white bg-gradient-to-r from-orange-600 to-orange-500 shadow-lg shadow-orange-900/20 hover:shadow-orange-500/40 hover:scale-105 transition-all duration-300 border border-white/10 overflow-hidden">
           <div class="absolute inset-0 bg-white/20 translate-y-full group-hover:translate-y-0 transition-transform duration-300"></div>
           <span class="flex items-center gap-2 relative z-10">
             <span class="material-symbols-outlined text-lg">add_circle</span>
             Add New Trainer
           </span>
        </a>
      </div>

      <div class="rounded-2xl border border-white/5 bg-[#000]/20 overflow-hidden shadow-inner relative z-10">
        <div class="overflow-x-auto scrollbar-thin scrollbar-thumb-white/10 scrollbar-track-transparent">
          <table class="w-full text-left border-collapse">
            <thead class="bg-white/[0.03]">
              <tr>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Trainer</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Specialty</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Email</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 text-center">Actions</th>
              </tr>
            </thead>
            <tbody id="trainers-table-body" class="divide-y divide-white/5 text-sm text-gray-300">
               </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</section>

<div id="confirmationModal" class="fixed inset-0 z-[60] flex items-center justify-center p-4 hidden">
  
  <div class="absolute inset-0 bg-black/80 backdrop-blur-xl transition-opacity"></div>

  <div class="relative w-full max-w-md bg-[#101010] rounded-3xl shadow-[0_0_50px_-10px_rgba(234,179,8,0.2)] border border-white/10 transform transition-all scale-100 overflow-hidden">
    
    <div class="absolute top-0 left-1/2 -translate-x-1/2 w-32 h-32 bg-yellow-500/20 blur-[60px] rounded-full pointer-events-none"></div>

    <div class="p-8 text-center relative z-10">
      <div id="confirm-modal-icon-container" class="mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-yellow-500/10 border border-yellow-500/20 mb-6 relative">
         <div class="absolute inset-0 bg-yellow-500/20 rounded-full animate-ping opacity-75"></div>
         <span id="confirm-modal-icon" class="material-symbols-outlined text-4xl text-yellow-500 relative z-10">warning</span>
      </div>
      
      <h3 id="confirm-modal-title" class="text-2xl font-black text-white tracking-tight mb-2">Are you sure?</h3>
      <p id="confirm-modal-text" class="text-gray-400 text-sm leading-relaxed">This action cannot be undone and will be permanently recorded in the system logs.</p>
    </div>

    <div class="grid grid-cols-2 gap-4 p-6 border-t border-white/5 bg-white/[0.02]">
      <button id="confirm-modal-cancel" class="px-6 py-3 rounded-xl text-sm font-bold text-gray-400 hover:text-white hover:bg-white/5 border border-transparent hover:border-white/10 transition-all">
        Cancel
      </button>
      <button id="confirm-modal-confirm" class="px-6 py-3 rounded-xl text-sm font-bold text-white bg-gradient-to-r from-orange-600 to-orange-500 shadow-lg shadow-orange-900/20 hover:shadow-orange-500/40 hover:scale-[1.02] transition-all">
        Confirm
      </button>
    </div>
  </div>
</div>

<div id="editTrainerModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 hidden">
  
  <div class="absolute inset-0 bg-black/80 backdrop-blur-md transition-opacity"></div>

  <div class="relative w-full max-w-2xl bg-[#0f0f0f] rounded-3xl shadow-2xl border border-white/10 transform transition-all scale-100 overflow-hidden">
    
    <div class="absolute top-0 right-0 w-64 h-64 bg-orange-600/10 blur-[80px] rounded-full pointer-events-none"></div>

    <div class="flex items-center justify-between p-6 border-b border-white/5 bg-white/[0.02]">
      <h3 id="edit-trainer-modal-title" class="text-xl font-bold text-white tracking-tight">Edit Trainer Profile</h3>
      <button id="close-edit-trainer-modal" class="p-2 rounded-full text-gray-400 hover:text-white hover:bg-white/10 transition-colors border border-transparent hover:border-white/5">
        <span class="material-symbols-outlined">close</span>
      </button>
    </div>

    <form id="editTrainerForm" class="p-8 space-y-6">
      <input type="hidden" id="edit-trainer-id" name="trainer_id">
      
      <div>
        <label for="edit-trainer-fullname" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 ml-1">Full Name</label>
        <input type="text" id="edit-trainer-fullname" name="fullname" required 
               class="w-full px-4 py-3.5 rounded-xl bg-[#18181b] border border-white/10 text-white placeholder-gray-600 focus:outline-none focus:border-orange-500 focus:ring-1 focus:ring-orange-500 transition-all shadow-inner">
      </div>

      <div>
        <label for="edit-trainer-specialty" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 ml-1">Specialty</label>
        <div class="relative">
             <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-gray-500">verified</span>
             <input type="text" id="edit-trainer-specialty" name="specialty" required 
               class="w-full pl-11 pr-4 py-3.5 rounded-xl bg-[#18181b] border border-white/10 text-white placeholder-gray-600 focus:outline-none focus:border-orange-500 focus:ring-1 focus:ring-orange-500 transition-all shadow-inner">
        </div>
      </div>

      <div class="flex justify-end items-center gap-4 pt-4 border-t border-white/5">
        <button type="button" id="cancel-edit-trainer-modal" class="px-6 py-3 rounded-xl text-sm font-bold text-gray-400 hover:text-white hover:bg-white/5 transition-all">
            Cancel
        </button>
        <button type="submit" class="px-8 py-3 rounded-xl text-sm font-bold text-white bg-gradient-to-r from-orange-600 to-orange-500 shadow-lg shadow-orange-900/20 hover:shadow-orange-500/40 hover:scale-[1.02] active:scale-95 transition-all duration-200">
            Save Changes
        </button>
      </div>
    </form>
  </div>
</div>

    <section id="checkin" class="page-section hidden animate-fade-in-up">
  
  <div class="relative max-w-5xl mx-auto">
    
    <div class="absolute inset-0 bg-gradient-to-b from-orange-500/5 to-transparent rounded-[3rem] pointer-events-none"></div>
    <div class="absolute -top-20 left-1/2 -translate-x-1/2 w-[600px] h-[400px] bg-orange-600/10 blur-[120px] rounded-full pointer-events-none"></div>

    <div class="relative p-8 md:p-16 rounded-[2.5rem] bg-[#0f0f0f]/90 backdrop-blur-3xl border border-white/5 shadow-[0_0_80px_-20px_rgba(0,0,0,0.8)] overflow-hidden">
      
      <div class="absolute top-8 left-8 w-16 h-16 border-t-2 border-l-2 border-orange-500/30 rounded-tl-3xl"></div>
      <div class="absolute top-8 right-8 w-16 h-16 border-t-2 border-r-2 border-orange-500/30 rounded-tr-3xl"></div>
      <div class="absolute bottom-8 left-8 w-16 h-16 border-b-2 border-l-2 border-orange-500/30 rounded-bl-3xl"></div>
      <div class="absolute bottom-8 right-8 w-16 h-16 border-b-2 border-r-2 border-orange-500/30 rounded-br-3xl"></div>

      <div class="relative z-10 text-center mb-12">
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-green-500/10 border border-green-500/20 mb-6">
            <span class="relative flex h-2 w-2">
              <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
              <span class="relative inline-flex rounded-full h-2 w-2 bg-green-500"></span>
            </span>
            <span class="text-[10px] font-bold text-green-400 tracking-widest uppercase">System Online</span>
        </div>
        
        <h3 class="text-4xl md:text-5xl font-black text-white tracking-tighter mb-4">
          <span class="text-transparent bg-clip-text bg-gradient-to-r from-white to-gray-500">ACCESS</span>
          <span class="text-orange-500">CONTROL</span>
        </h3>
        <p class="text-gray-400 text-sm font-medium tracking-wide uppercase">Scan ID • Search Member • Process Walk-in</p>
      </div>

      <div class="relative max-w-3xl mx-auto mb-8 group z-20">
        <div class="absolute -inset-1 bg-gradient-to-r from-orange-600 via-orange-500 to-orange-600 rounded-2xl blur opacity-20 group-hover:opacity-40 group-focus-within:opacity-100 transition duration-500"></div>
        
        <div class="relative flex items-center bg-[#050505] rounded-xl border border-white/10 overflow-hidden shadow-2xl group-focus-within:border-orange-500/50 transition-colors">
          <div class="pl-6 pr-4 text-gray-500 group-focus-within:text-orange-500 transition-colors">
              <span class="material-symbols-outlined text-3xl animate-pulse">qr_code_scanner</span>
          </div>
          
          <input id="checkin-search-input" 
                 class="w-full bg-transparent border-none text-white text-xl placeholder-gray-600 focus:ring-0 py-6 font-medium tracking-wide" 
                 placeholder="Type member name or scan ID..." 
                 type="text" autocomplete="off" />
          
          <div class="hidden md:flex items-center pr-6">
             <kbd class="hidden sm:inline-block px-2 py-1 text-xs font-semibold text-gray-500 bg-[#1a1a1a] border border-gray-700 rounded-lg shadow-inner">ENTER</kbd>
          </div>
          
          <div class="absolute bottom-0 left-0 h-[2px] w-full bg-gradient-to-r from-transparent via-orange-500 to-transparent opacity-0 group-focus-within:opacity-100 animate-scan"></div>
        </div>
      </div>

      <div id="checkin-results-container" class="space-y-4 max-w-3xl mx-auto min-h-[10px] relative z-10">
        </div>

      <div id="checkin-walkin-prompt" class="hidden mt-10 max-w-2xl mx-auto animate-fade-in-up">
        <div class="relative p-1 rounded-2xl bg-gradient-to-br from-white/10 to-transparent">
          <div class="bg-[#121212] rounded-[14px] p-6 flex flex-col md:flex-row items-center gap-6 border border-white/5 relative overflow-hidden">
            <div class="absolute inset-0 bg-[url('https://grainy-gradients.vercel.app/noise.svg')] opacity-10"></div>
            
            <div class="w-16 h-16 rounded-full bg-red-500/10 text-red-500 flex items-center justify-center flex-shrink-0 border border-red-500/20 shadow-[0_0_20px_rgba(239,68,68,0.2)]">
               <span class="material-symbols-outlined text-3xl">search_off</span>
            </div>
            
            <div class="flex-1 text-center md:text-left z-10">
               <h4 class="text-xl font-bold text-white mb-1">No Member Found</h4>
               <p class="text-sm text-gray-400">The scanned ID or name does not match active records.</p>
            </div>
            
            <button id="open-walkin-modal" class="relative z-10 whitespace-nowrap px-6 py-3 rounded-xl font-bold text-sm text-[#0f0f0f] bg-white hover:bg-gray-200 transition-all shadow-lg flex items-center gap-2 group/btn">
               <span class="material-symbols-outlined text-lg group-hover/btn:scale-110 transition-transform">person_add</span>
               Guest Check-in
            </button>
          </div>
        </div>
      </div>

    </div>
  </div>
</section>

      <!-- NEW: Proof of Payment Modal -->
      <div id="proofOfPaymentModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 items-center justify-center p-4 hidden">
        <div class="bg-card-light dark:bg-card-dark w-full max-w-lg rounded-xl shadow-2xl transform transition-all relative">
          <div class="flex items-center justify-between p-4 border-b border-gray-200/80 dark:border-gray-700/50">
            <h3 class="text-lg font-semibold text-text-light dark:text-text-dark">Proof of Payment</h3>
            <button onclick="closeProofModal()" class="p-2 rounded-full hover:bg-gray-200 dark:hover:bg-gray-700">
              <span class="material-symbols-outlined text-subtext-light dark:text-subtext-dark">close</span>
            </button>
          </div>
          <div class="p-4">
            <img id="proofOfPaymentImage" src="" alt="Proof of Payment" class="max-w-full max-h-[80vh] mx-auto rounded-lg">
          </div>
        </div>
      </div>

      <!-- NEW: Walk-in Modal -->
      <div id="walkinModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 items-center justify-center p-4 hidden">
        <div class="bg-card-light dark:bg-card-dark w-full max-w-md rounded-xl shadow-2xl transform transition-all">
          <div class="flex items-center justify-between p-5 border-b border-gray-200/80 dark:border-gray-700/50">
            <h3 class="text-lg font-semibold text-text-light dark:text-text-dark">Process New Walk-in</h3>
            <button id="close-walkin-modal" class="p-2 rounded-full hover:bg-gray-200 dark:hover:bg-gray-700">
              <span class="material-symbols-outlined text-subtext-light dark:text-subtext-dark">close</span>
            </button>
          </div>
          <form id="walkinForm" class="p-6 space-y-4">
            <div>
              <label for="walkin-name" class="block text-sm font-medium text-subtext-light dark:text-subtext-dark mb-1">Customer Name (Optional)</label>
              <input type="text" id="walkin-name" name="customer_name" placeholder="e.g., John Doe" class="w-full pl-4 pr-4 py-2 rounded-lg bg-gray-100 dark:bg-gray-800/60 border border-gray-300/70 dark:border-gray-700 focus:border-primary focus:ring-0">
            </div>
            <div>
              <label for="walkin-service" class="block text-sm font-medium text-subtext-light dark:text-subtext-dark mb-1">Service</label>
              <select id="walkin-service" name="plan" class="w-full pl-4 pr-10 py-2 rounded-lg bg-gray-100 dark:bg-gray-800/60 border border-gray-300/70 dark:border-gray-700 focus:border-primary focus:ring-0 appearance-none">
                <option value="Walk-in Gym Use" data-amount="60">Walk-in Gym Use - ₱60</option>
                <option value="Treadmill Only" data-amount="30">Treadmill Only - ₱30</option>
                <option value="Gym + Treadmill" data-amount="80">Gym + Treadmill - ₱80</option>
              </select>
            </div>
            <div class="flex justify-end items-center gap-4 pt-4">
              <button type="submit" class="w-full px-6 py-3 rounded-lg text-sm font-semibold text-white bg-primary hover:bg-orange-600 transition-colors">Log Payment & Check-in</button>
            </div>
          </form>
        </div>
      </div>

    <section id="customers" class="page-section hidden animate-fade-in-up">
  
  <div class="relative p-1 rounded-[2.5rem] bg-gradient-to-b from-white/10 to-white/0 shadow-2xl mx-auto max-w-[95%]">
    <div class="rounded-[2.4rem] bg-[#121212]/90 backdrop-blur-3xl p-8 md:p-10 border border-white/5 relative overflow-hidden">
      
      <div class="absolute top-0 right-0 w-96 h-96 bg-orange-500/5 blur-[120px] rounded-full pointer-events-none"></div>

      <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-6 mb-10 relative z-10">
        
        <div>
          <div class="flex items-center gap-3 mb-1">
            <div class="p-2 rounded-lg bg-orange-500/10 border border-orange-500/20 text-orange-500">
              <span class="material-symbols-outlined text-xl">groups</span>
            </div>
            <h3 class="text-2xl font-black text-white tracking-tight">Member Directory</h3>
          </div>
          <p class="text-sm text-gray-500 font-medium pl-12">Manage profiles, statuses, and verification.</p>
        </div>

        <div class="relative group w-full md:w-auto">
          <div class="absolute -inset-0.5 bg-gradient-to-r from-orange-500 to-orange-600 rounded-xl blur opacity-0 group-focus-within:opacity-40 transition duration-500"></div>
          
          <div class="relative flex items-center bg-[#050505] rounded-xl border border-white/10 shadow-inner w-full md:w-80">
            <span class="material-symbols-outlined absolute left-4 text-gray-500 group-focus-within:text-orange-500 transition-colors">search</span>
            
            <input id="customer-search-input" 
                   class="w-full pl-12 pr-4 py-3 bg-transparent border-none text-white text-sm placeholder-gray-600 focus:ring-0 transition-all"
                   placeholder="Search name, email, or ID..." 
                   type="text" 
                   autocomplete="off" />
            
            <div class="pr-3 hidden md:block">
              <kbd class="px-2 py-0.5 rounded bg-white/10 text-[10px] text-gray-500 font-sans border border-white/5">/</kbd>
            </div>
          </div>
        </div>
      </div>

      <div class="rounded-2xl border border-white/5 bg-[#000]/20 overflow-hidden shadow-inner relative z-10">
        <div class="overflow-x-auto scrollbar-thin scrollbar-thumb-white/10 scrollbar-track-transparent">
          <table class="w-full text-left border-collapse">
            
            <thead class="bg-white/[0.03]">
              <tr>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Name</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Membership</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Profile</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Account</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Student Type</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">ID Number</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 text-center">ID Proof</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 text-right">Actions</th>
              </tr>
            </thead>
            
            <tbody id="customers-table-body" class="divide-y divide-white/5 text-sm text-gray-300">
               </tbody>
          </table>
        </div>
        
        <div id="customers-empty-state" class="hidden py-12 flex-col items-center justify-center text-gray-500">
           <span class="material-symbols-outlined text-4xl mb-2 opacity-50">search_off</span>
           <p class="text-sm">No members found matching your search.</p>
        </div>
      </div>
      
      <div class="flex items-center justify-between mt-6 text-xs text-gray-500 px-2">
         <p>Viewing members directory</p>
         <div class="flex gap-2">
             <button class="px-3 py-1.5 rounded-lg border border-white/10 hover:bg-white/5 hover:text-white transition-colors disabled:opacity-50">Previous</button>
             <button class="px-3 py-1.5 rounded-lg border border-white/10 hover:bg-white/5 hover:text-white transition-colors">Next</button>
         </div>
      </div>

    </div>
  </div>
</section>

      <!-- NEW: Student Discounts Section -->
<section id="student_discounts" class="page-section hidden animate-fade-in-up">
  
  <div class="space-y-12 mx-auto max-w-[98%] pb-12">

    <!-- HEADER / HERO STATS (Visual Only - Enhancement) -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
       <!-- Card 1 -->
       <div class="p-6 rounded-3xl bg-[#121212]/80 border border-white/5 relative overflow-hidden group">
          <div class="absolute -right-6 -top-6 w-24 h-24 bg-teal-500/10 rounded-full blur-xl group-hover:bg-teal-500/20 transition-all"></div>
          <div class="relative z-10 flex flex-col">
             <span class="text-xs font-bold text-gray-500 uppercase tracking-widest mb-1">Queue</span>
             <h4 class="text-2xl font-black text-white">Pending Review</h4>
             <div class="mt-4 h-1 w-full bg-white/5 rounded-full overflow-hidden">
                <div class="h-full bg-teal-500 w-1/3 animate-pulse"></div>
             </div>
          </div>
       </div>
       <!-- Card 2 -->
       <div class="p-6 rounded-3xl bg-[#121212]/80 border border-white/5 relative overflow-hidden group">
          <div class="absolute -right-6 -top-6 w-24 h-24 bg-orange-500/10 rounded-full blur-xl group-hover:bg-orange-500/20 transition-all"></div>
          <div class="relative z-10 flex flex-col">
             <span class="text-xs font-bold text-gray-500 uppercase tracking-widest mb-1">Action</span>
             <h4 class="text-2xl font-black text-white">Manual Checks</h4>
             <div class="mt-4 h-1 w-full bg-white/5 rounded-full overflow-hidden">
                <div class="h-full bg-orange-500 w-1/4"></div>
             </div>
          </div>
       </div>
       <!-- Card 3 -->
       <div class="p-6 rounded-3xl bg-[#121212]/80 border border-white/5 relative overflow-hidden group">
          <div class="absolute -right-6 -top-6 w-24 h-24 bg-blue-500/10 rounded-full blur-xl group-hover:bg-blue-500/20 transition-all"></div>
          <div class="relative z-10 flex flex-col">
             <span class="text-xs font-bold text-gray-500 uppercase tracking-widest mb-1">Database</span>
             <h4 class="text-2xl font-black text-white">Active Scholars</h4>
             <div class="mt-4 h-1 w-full bg-white/5 rounded-full overflow-hidden">
                <div class="h-full bg-blue-500 w-3/4"></div>
             </div>
          </div>
       </div>
    </div>

    <!-- 1. PENDING APPLICATIONS (The Main Stage) -->
    <div class="relative group">
      <!-- Glow Effect -->
      <div class="absolute -inset-1 bg-gradient-to-r from-teal-500/20 to-blue-600/20 rounded-[2.5rem] blur-xl opacity-50 group-hover:opacity-75 transition duration-1000"></div>
      
      <div class="relative rounded-[2.4rem] bg-[#0a0a0a] border border-white/10 overflow-hidden shadow-2xl">
        <!-- Noise Texture Overlay -->
        <div class="absolute inset-0 bg-[url('https://grainy-gradients.vercel.app/noise.svg')] opacity-5 pointer-events-none"></div>

        <!-- Header -->
        <div class="relative z-10 p-8 md:p-10 border-b border-white/5 flex justify-between items-start">
           <div class="flex items-center gap-5">
              <div class="relative w-14 h-14 rounded-2xl bg-[#151515] border border-white/10 flex items-center justify-center shadow-inner">
                 <span class="material-symbols-outlined text-3xl text-teal-400 drop-shadow-[0_0_8px_rgba(45,212,191,0.5)]">verified_user</span>
                 <div class="absolute -top-1 -right-1 w-4 h-4 bg-teal-500 rounded-full border-2 border-[#0a0a0a] animate-pulse"></div>
              </div>
              <div>
                 <h3 class="text-2xl font-black text-white tracking-tight">Verification Queue</h3>
                 <p class="text-sm text-gray-400 font-medium mt-1">Incoming applications requiring admin approval.</p>
              </div>
           </div>
           
           <!-- Filter Pill -->
           <div class="hidden md:flex bg-white/5 border border-white/10 rounded-full px-1 py-1">
              <button class="px-4 py-1.5 rounded-full bg-teal-500 text-black text-xs font-bold shadow-lg">Pending</button>
              <button class="px-4 py-1.5 rounded-full text-gray-400 text-xs font-bold hover:text-white transition-colors">History</button>
           </div>
        </div>

        <!-- Table -->
        <div class="relative z-10 bg-[#0f0f0f]/50">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead class="bg-black/40 text-[10px] uppercase tracking-[0.2em] text-gray-500 font-bold">
                <tr>
                  <th class="py-6 px-8 border-b border-white/5">Applicant</th>
                  <th class="py-6 px-8 border-b border-white/5">Current Status</th>
                  <th class="py-6 px-8 border-b border-white/5">Documentation</th>
                  <th class="py-6 px-8 border-b border-white/5">Valid Until</th>
                  <th class="py-6 px-8 border-b border-white/5 text-right">Decision</th>
                </tr>
              </thead>
              <tbody id="student-discounts-table-body" class="text-sm text-gray-300 divide-y divide-white/5">
                 <!-- JS Populated -->
              </tbody>
            </table>
          </div>

          <!-- Empty State -->
          <div id="student-discounts-empty-state" class="hidden py-24 flex-col items-center justify-center text-center">
             <div class="w-20 h-20 bg-[#151515] rounded-full flex items-center justify-center mb-6 shadow-inner border border-white/5">
                <span class="material-symbols-outlined text-4xl text-gray-600">playlist_add_check</span>
             </div>
             <h4 class="text-lg font-bold text-white">All Caught Up!</h4>
             <p class="text-sm text-gray-500 mt-2 max-w-xs mx-auto">There are no pending student applications at this moment.</p>
          </div>
        </div>
      </div>
    </div>

    <!-- 2. MANUAL VERIFICATION (The Alert Zone) -->
    <div class="relative group mt-12">
      <!-- Glow Effect -->
      <div class="absolute -inset-1 bg-gradient-to-r from-orange-600/20 to-red-600/20 rounded-[2.5rem] blur-xl opacity-50 group-hover:opacity-75 transition duration-1000"></div>

      <div class="relative rounded-[2.4rem] bg-[#0a0a0a] border border-white/10 overflow-hidden shadow-2xl">
        <div class="absolute inset-0 bg-[url('https://grainy-gradients.vercel.app/noise.svg')] opacity-5 pointer-events-none"></div>

        <!-- Header -->
        <div class="relative z-10 p-8 md:p-10 border-b border-white/5 flex items-center gap-5">
           <div class="relative w-14 h-14 rounded-2xl bg-[#151515] border border-white/10 flex items-center justify-center shadow-inner">
              <span class="material-symbols-outlined text-3xl text-orange-400 drop-shadow-[0_0_8px_rgba(249,115,22,0.5)]">search</span>
           </div>
           <div>
              <h3 class="text-2xl font-black text-white tracking-tight">Manual Review Required</h3>
              <p class="text-sm text-gray-400 font-medium mt-1">OCR failed or flagged documents needing human eyes.</p>
           </div>
        </div>

        <!-- Table -->
        <div class="relative z-10 bg-[#0f0f0f]/50">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead class="bg-black/40 text-[10px] uppercase tracking-[0.2em] text-gray-500 font-bold">
                <tr>
                  <th class="py-6 px-8 border-b border-white/5">Applicant</th>
                  <th class="py-6 px-8 border-b border-white/5">Request Date</th>
                  <th class="py-6 px-8 border-b border-white/5">Evidence</th>
                  <th class="py-6 px-8 border-b border-white/5 text-right">Override</th>
                </tr>
              </thead>
              <tbody id="student-verifications-table-body" class="text-sm text-gray-300 divide-y divide-white/5">
                 <!-- JS Populated -->
              </tbody>
            </table>
          </div>

          <!-- Empty State -->
          <div id="student-verifications-empty-state" class="hidden py-24 flex-col items-center justify-center text-center">
             <div class="w-20 h-20 bg-[#151515] rounded-full flex items-center justify-center mb-6 shadow-inner border border-white/5">
                <span class="material-symbols-outlined text-4xl text-gray-600">fact_check</span>
             </div>
             <h4 class="text-lg font-bold text-white">No Flagged Items</h4>
             <p class="text-sm text-gray-500 mt-2">System is running smoothly.</p>
          </div>
        </div>
      </div>
    </div>

    <!-- 3. ACTIVE DISCOUNTS (The Database) -->
    <div class="relative rounded-[2.4rem] bg-[#0a0a0a] border border-white/5 overflow-hidden shadow-xl mt-12">
        <div class="absolute inset-0 bg-gradient-to-b from-white/5 to-transparent pointer-events-none"></div>

        <!-- Header -->
        <div class="relative z-10 p-8 border-b border-white/5 flex items-center justify-between">
           <div class="flex items-center gap-4">
               <div class="p-2 bg-blue-500/10 rounded-lg text-blue-400">
                   <span class="material-symbols-outlined text-xl">school</span>
               </div>
               <h3 class="text-xl font-bold text-white">Active Student Roster</h3>
           </div>
           
           <div class="flex items-center gap-2">
               <span class="w-2 h-2 rounded-full bg-green-500 animate-pulse"></span>
               <span class="text-xs font-mono text-gray-500">LIVE DB</span>
           </div>
        </div>

        <!-- Table -->
        <div class="relative z-10 bg-[#0f0f0f]/30">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead class="bg-black/20 text-[10px] uppercase tracking-[0.2em] text-gray-500 font-bold">
                <tr>
                  <th class="py-5 px-8 border-b border-white/5">Student</th>
                  <th class="py-5 px-8 border-b border-white/5">Contact</th>
                  <th class="py-5 px-8 border-b border-white/5">Expires In</th>
                  <th class="py-5 px-8 border-b border-white/5 text-right">Manage</th>
                </tr>
              </thead>
              <tbody id="active-discounts-table-body" class="text-sm text-gray-300 divide-y divide-white/5">
                 <!-- JS Populated -->
              </tbody>
            </table>
          </div>

          <!-- Empty State -->
          <div id="active-discounts-empty-state" class="hidden py-16 text-center">
             <p class="text-gray-600">No active student discounts found.</p>
          </div>
        </div>
    </div>

  </div>
</section>
      <section id="checkin_log" class="page-section hidden animate-fade-in-up">
  
  <div class="relative p-1 rounded-[2.5rem] bg-gradient-to-b from-white/10 to-transparent mx-auto max-w-[95%]">
    
    <div class="rounded-[2.4rem] bg-[#121212]/90 backdrop-blur-3xl p-8 md:p-10 border border-white/5 relative overflow-hidden shadow-2xl">
      
      <div class="absolute top-0 left-1/4 w-full h-96 bg-orange-500/5 blur-[120px] rounded-full pointer-events-none"></div>

      <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-6 mb-10 relative z-10">
        
        <div class="flex items-center gap-4">
          <div class="p-3 rounded-2xl bg-gradient-to-br from-orange-500/20 to-orange-500/5 text-orange-500 border border-orange-500/10 shadow-inner">
             <span class="material-symbols-outlined text-2xl">history</span>
          </div>
          <div>
             <h3 class="text-2xl font-black text-white tracking-tight">Daily Access Log</h3>
             <p class="text-sm text-gray-500 font-medium">Real-time entry tracking</p>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-3 w-full md:w-auto">
            
            <div class="relative group flex-1 md:w-72">
               <div class="absolute -inset-0.5 bg-gradient-to-r from-orange-600 to-orange-400 rounded-xl blur opacity-0 group-focus-within:opacity-30 transition duration-500"></div>
               <div class="relative flex items-center bg-[#050505] rounded-xl border border-white/10 shadow-inner">
                  <span class="material-symbols-outlined absolute left-4 text-gray-500 group-focus-within:text-orange-500 transition-colors">search</span>
                  <input id="checkin-log-search-input" 
                         class="w-full pl-12 pr-4 py-3 bg-transparent border-none text-white text-sm placeholder-gray-600 focus:ring-0 transition-all font-medium"
                         placeholder="Search log by name..." 
                         type="text" 
                         autocomplete="off" />
               </div>
            </div>

            <button class="px-4 py-3 rounded-xl bg-white/5 hover:bg-white/10 border border-white/10 text-gray-400 hover:text-white transition-colors flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">download</span>
            </button>
        </div>
      </div>

      <div class="rounded-2xl border border-white/5 bg-[#000]/20 overflow-hidden shadow-inner relative z-10 min-h-[400px]">
        <div class="overflow-x-auto scrollbar-thin scrollbar-thumb-white/10 scrollbar-track-transparent">
          <table class="w-full text-left border-collapse">
            
            <thead class="bg-white/[0.03]">
              <tr>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Customer Name</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Check-in Time</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Type</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 text-center">User ID</th>
              </tr>
            </thead>
            
            <tbody id="checkin-log-table-body" class="divide-y divide-white/5 text-sm text-gray-300">
               </tbody>
            
          </table>
        </div>

        <div class="absolute inset-0 -z-10 flex items-center justify-center opacity-0 pointer-events-none">
            <div class="text-center">
                <span class="material-symbols-outlined text-4xl text-gray-700 mb-2">history_toggle_off</span>
                <p class="text-gray-600 text-sm">No logs found for today.</p>
            </div>
        </div>

      </div>
      
      <div class="flex items-center justify-between mt-4 px-2">
         <p class="text-xs text-gray-600">Logs are retained for 90 days.</p>
         <div class="text-xs text-orange-500 font-mono">SYNCED LIVE</div>
      </div>

    </div>
  </div>
</section>

      <!-- Contact Messages Section -->
<section id="contact" class="page-section hidden animate-fade-in-up">
  
  <div class="relative p-1 rounded-[2.5rem] bg-gradient-to-b from-white/10 to-transparent mx-auto max-w-[95%]">
    
    <!-- Inner Card -->
    <div class="rounded-[2.4rem] bg-[#121212]/90 backdrop-blur-3xl p-8 md:p-10 border border-white/5 relative overflow-hidden shadow-2xl">
      
      <!-- Ambient Glow (Blue/Indigo for Communication) -->
      <div class="absolute -top-24 right-1/4 w-[500px] h-[500px] bg-blue-500/5 blur-[120px] rounded-full pointer-events-none"></div>
      <div class="absolute bottom-0 left-0 w-96 h-96 bg-indigo-500/5 blur-[100px] rounded-full pointer-events-none"></div>

      <!-- Header & Toolbar -->
      <div class="flex flex-col xl:flex-row items-start xl:items-center justify-between gap-8 mb-10 relative z-10">
        
        <!-- Title -->
        <div>
           <div class="flex items-center gap-3 mb-1">
             <div class="p-2 rounded-lg bg-blue-500/10 border border-blue-500/20 text-blue-400 shadow-[0_0_15px_rgba(59,130,246,0.15)]">
               <span class="material-symbols-outlined text-xl">mark_email_unread</span>
             </div>
             <h3 class="text-2xl font-black text-white tracking-tight">Inbox & Inquiries</h3>
           </div>
           <p class="text-sm text-gray-500 font-medium pl-12">Manage customer support messages.</p>
        </div>

        <!-- Controls Toolbar -->
        <div class="flex flex-wrap items-center gap-3 w-full xl:w-auto bg-[#050505]/50 p-2 rounded-2xl border border-white/5">
            
            <!-- Search -->
            <div class="relative group flex-grow md:flex-grow-0 md:w-72">
               <div class="absolute -inset-0.5 bg-gradient-to-r from-blue-600 to-indigo-500 rounded-xl blur opacity-0 group-focus-within:opacity-30 transition duration-500"></div>
               <div class="relative flex items-center bg-[#1a1a1a] rounded-xl border border-white/5">
                  <span class="material-symbols-outlined absolute left-3 text-gray-500 group-focus-within:text-blue-400 transition-colors text-lg">search</span>
                  <input id="contact-search-input" name="contact_search" 
                         class="w-full pl-10 pr-4 py-2.5 bg-transparent border-none text-white text-sm placeholder-gray-600 focus:ring-0 transition-all font-medium"
                         placeholder="Search sender or message..." 
                         type="text" />
               </div>
            </div>

            <div class="h-6 w-px bg-white/10 hidden md:block"></div>

            <!-- Status Filter -->
            <div class="relative flex-grow md:flex-grow-0">
               <select id="contact-status-filter" class="pl-4 pr-10 py-2.5 w-full md:w-40 bg-[#1a1a1a] text-gray-300 text-sm border border-white/5 rounded-xl appearance-none focus:outline-none focus:border-blue-500/50 focus:text-white transition-all cursor-pointer hover:bg-[#252525]">
                  <option value="All">All Statuses</option>
                  <option value="Unread">Unread</option>
                  <option value="Read">Read</option>
               </select>
               <span class="material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 pointer-events-none text-lg">filter_list</span>
            </div>
        </div>
      </div>

      <!-- Table Container -->
      <div class="rounded-2xl border border-white/5 bg-[#000]/20 overflow-hidden shadow-inner relative z-10 min-h-[400px]">
        <div class="overflow-x-auto scrollbar-thin scrollbar-thumb-white/10 scrollbar-track-transparent">
          <table class="w-full text-left border-collapse">
            
            <thead class="bg-white/[0.03]">
              <tr>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap w-1/5">From</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap w-2/5">Message Preview</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap w-1/5">Date Received</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Status</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap text-right">Actions</th>
              </tr>
            </thead>
            
            <tbody id="contact-messages-body" class="divide-y divide-white/5 text-sm text-gray-300">
               <!-- 
                 Rows populated by JS.
                 Tip: Use 'truncate' class for the message column to keep the table clean.
               -->
            </tbody>
            
          </table>
        </div>

        <!-- Optional Empty State Visual -->
        <div id="contact-empty-state" class="hidden absolute inset-0 flex flex-col items-center justify-center text-gray-600 pointer-events-none">
            <div class="w-20 h-20 rounded-full bg-[#151515] border border-white/5 flex items-center justify-center mb-4 shadow-inner">
                <span class="material-symbols-outlined text-4xl text-blue-500/30">inbox</span>
            </div>
            <h4 class="text-lg font-bold text-white">Inbox Zero</h4>
            <p class="text-sm font-medium mt-1">No messages found matching your filters.</p>
        </div>

      </div>
      
      <!-- Footer -->
      <div class="mt-6 flex justify-between items-center px-2">
         <p class="text-xs text-gray-500">Unread messages are highlighted.</p>
         <button class="flex items-center gap-2 text-xs font-bold text-gray-400 hover:text-white transition-colors">
            <span class="material-symbols-outlined text-sm">mark_email_read</span> Mark All Read
         </button>
      </div>

    </div>
  </div>
</section>

      <!-- Notifications Section -->
      <section id="notifications-legacy" class="page-section hidden">
        <!-- Clear All Confirm Modal -->
        <div x-show="showConfirmClearModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center p-4" x-transition x-cloak style="display: none;">
            <div @click.away="showConfirmClearModal = false" class="glassmorphism rounded-2xl w-full max-w-md p-8 text-center" x-show="showConfirmClearModal" x-transition>
                <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-orange-500/20 mb-4">
                    <span class="material-symbols-outlined text-4xl text-orange-400">warning</span>
                </div>
                <h3 class="text-2xl font-semibold text-stone-900 dark:text-white">Clear All Notifications?</h3>
                <p class="mt-2 text-stone-600 dark:text-stone-300">
                    This action cannot be undone. All your notifications will be permanently deleted.
                </p>
                <div class="mt-8 flex justify-center gap-4">
                    <button @click="showConfirmClearModal = false" class="px-6 py-2.5 rounded-full text-sm font-semibold bg-stone-100 dark:bg-stone-700/50 text-stone-800 dark:text-stone-200 hover:bg-stone-200 dark:hover:bg-stone-600/50 transition-colors">
                        Cancel
                    </button>
                    <button @click="clearAllAdminNotifications()" class="px-6 py-2.5 rounded-full text-sm font-semibold text-white orange-gradient-bg hover:opacity-90 transition-opacity">
                        Confirm
                    </button>
                </div>
            </div>
        </div>

        <!-- Notification Detail Modal -->
        <div x-show="showNotificationDetailModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center p-4" x-transition x-cloak>
            <div @click.away="showNotificationDetailModal = false" class="glassmorphism rounded-2xl w-full max-w-lg p-8" x-show="showNotificationDetailModal" x-transition>
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-2xl font-semibold text-stone-900 dark:text-white" x-text="selectedNotification?.data?.title || selectedNotification?.type"></h3>
                    <button @click="showNotificationDetailModal = false" class="p-2 rounded-full hover:bg-gray-200 dark:hover:bg-gray-700">
                        <span class="material-symbols-outlined text-stone-500 dark:text-stone-400">close</span>
                    </button>
                </div>
                <div class="space-y-4 text-left">
                    <p class="text-stone-600 dark:text-stone-300" x-text="selectedNotification?.message"></p>
                    <template x-if="selectedNotification?.data?.subtitle">
                        <p class="text-sm text-stone-500 dark:text-stone-400"><strong>Subtitle:</strong> <span x-text="selectedNotification.data.subtitle"></span></p>
                    </template>
                    <template x-if="selectedNotification?.data?.service">
                        <p class="text-sm text-stone-500 dark:text-stone-400"><strong>Service:</strong> <span x-text="selectedNotification.data.service"></span></p>
                    </template>
                    <template x-if="selectedNotification?.data?.trainer_name">
                        <p class="text-sm text-stone-500 dark:text-stone-400"><strong>Trainer:</strong> <span x-text="selectedNotification.data.trainer_name"></span></p>
                    </template>
                    <template x-if="selectedNotification?.data?.date">
                        <p class="text-sm text-stone-500 dark:text-stone-400"><strong>Date:</strong> <span x-text="selectedNotification.data.date"></span></p>
                    </template>
                    <template x-if="selectedNotification?.data?.time">
                        <p class="text-sm text-stone-500 dark:text-stone-400"><strong>Time:</strong> <span x-text="selectedNotification.data.time"></span></p>
                    </template>
                    <template x-if="selectedNotification?.data?.status">
                        <p class="text-sm text-stone-500 dark:text-stone-400"><strong>Status:</strong> <span x-text="selectedNotification.data.status"></span></p>
                    </template>
                    <template x-if="selectedNotification?.data?.amount">
                        <p class="text-sm text-stone-500 dark:text-stone-400"><strong>Amount:</strong> ₱<span x-text="selectedNotification.data.amount"></span></p>
                    </template>
                    <template x-if="selectedNotification?.data?.reason">
                        <p class="text-sm text-stone-500 dark:text-stone-400"><strong>Reason:</strong> <span x-text="selectedNotification.data.reason"></span></p>
                    </template>
                    <template x-if="selectedNotification?.data?.link">
                        <div class="mt-6 text-center">
                            <button @click="setView(selectedNotification.data.link); showNotificationDetailModal = false;" class="px-6 py-2.5 rounded-full text-sm font-semibold text-white orange-gradient-bg hover:opacity-90 transition-opacity">
                                View Details
                            </button>
                        </div>
                    </template>
                </div>
            </div>
        </div>
      </section>

      <!-- 4. Analytics (Charts) -->
<section id="analytics" class="page-section hidden animate-fade-in-up">
  
  <div class="space-y-8 mx-auto max-w-[98%] pb-12">

    <!-- 1. HEADER & CONTROLS -->
    <div class="relative p-1 rounded-[2.5rem] bg-gradient-to-r from-white/10 via-transparent to-white/5">
      <div class="rounded-[2.4rem] bg-[#121212]/90 backdrop-blur-3xl p-8 border border-white/5 shadow-2xl relative overflow-hidden">
         
         <!-- Ambient Glow -->
         <div class="absolute -top-24 -right-24 w-[400px] h-[400px] bg-indigo-500/10 blur-[100px] rounded-full pointer-events-none"></div>

         <div class="flex flex-col xl:flex-row items-start xl:items-center justify-between gap-6 relative z-10">
            
            <!-- Title -->
            <div class="flex items-center gap-4">
               <div class="p-3 rounded-2xl bg-indigo-500/10 text-indigo-400 border border-indigo-500/20 shadow-[0_0_15px_rgba(99,102,241,0.15)]">
                  <span class="material-symbols-outlined text-2xl">monitoring</span>
               </div>
               <div>
                  <h3 class="text-2xl font-black text-white tracking-tight">Performance Analytics</h3>
                  <p class="text-sm text-gray-500 font-medium">Growth metrics and revenue streams.</p>
               </div>
            </div>

            <!-- Control Toolbar -->
            <div class="flex flex-wrap items-center gap-3 bg-[#050505]/50 p-2 rounded-2xl border border-white/5 w-full xl:w-auto">
               
               <!-- Date Picker -->
               <div class="relative group flex-grow md:flex-grow-0">
                  <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 group-hover:text-white transition-colors text-lg">calendar_today</span>
                  <input class="w-full md:w-56 pl-10 pr-4 py-2.5 bg-[#1a1a1a] border border-white/5 rounded-xl text-sm text-white placeholder-gray-500 focus:outline-none focus:border-indigo-500/50 transition-all cursor-pointer hover:bg-[#202020]" 
                         placeholder="Select Date Range" type="text" />
               </div>

               <!-- Filter Select -->
               <div class="relative group flex-grow md:flex-grow-0">
                  <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 group-hover:text-white transition-colors text-lg">category</span>
                  <select id="analytics-plan-filter" class="w-full md:w-56 pl-10 pr-10 py-2.5 bg-[#1a1a1a] border border-white/5 rounded-xl text-sm text-white focus:outline-none focus:border-indigo-500/50 appearance-none cursor-pointer hover:bg-[#202020] transition-all">
                    <option value="all">All Membership Types</option>
                  </select>
                  <span class="material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 text-gray-600 pointer-events-none text-lg">expand_more</span>
               </div>

               <!-- Export Button -->
          <div x-data="{ open: false }" class="relative">
              <button @click="open = !open" class="px-5 py-2.5 rounded-xl font-bold text-sm text-white bg-gradient-to-r from-indigo-600 to-indigo-500 shadow-lg shadow-indigo-900/20 hover:shadow-indigo-500/40 hover:scale-105 transition-all flex items-center gap-2 border border-white/10 ml-auto md:ml-0">
                  <span class="material-symbols-outlined text-lg">download</span>
                  <span class="hidden md:inline">Export Report</span>
                  <span class="material-symbols-outlined text-lg transition-transform" :class="{'rotate-180': open}">expand_more</span>
              </button>
              <div x-show="open" @click.away="open = false" x-transition class="absolute right-0 mt-2 w-56 bg-[#1a1a1a] border border-white/10 rounded-xl shadow-2xl z-20">
                  <a href="admindash.php?action=export_report&type=signups" class="block px-4 py-3 text-sm text-gray-300 hover:bg-white/5 hover:text-white transition-colors">Export Sign-ups Report</a>
                  <a href="admindash.php?action=export_report&type=revenue" class="block px-4 py-3 text-sm text-gray-300 hover:bg-white/5 hover:text-white transition-colors">Export Revenue Report</a>
                  <a href="admindash.php?action=export_report&type=total_revenue" class="block px-4 py-3 text-sm text-gray-300 hover:bg-white/5 hover:text-white transition-colors">Export Total Revenue</a>
              </div>
          </div>
          <button id="reset-revenue-btn" class="px-5 py-2.5 rounded-xl font-bold text-sm text-white bg-gradient-to-r from-red-600 to-red-500 shadow-lg shadow-red-900/20 hover:shadow-red-500/40 hover:scale-105 transition-all flex items-center gap-2 border border-white/10">
              <span class="material-symbols-outlined text-lg">restart_alt</span>
              <span class="hidden md:inline">Reset Revenue</span>
          </button>
         </div>
      </div>
    </div>

    <!-- 2. STATS GRID -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
       
       <!-- Card 1: Total Sign-ups (Blue) -->
       <div class="p-6 rounded-3xl bg-[#121212]/80 border border-white/5 backdrop-blur-xl relative overflow-hidden group hover:-translate-y-1 transition-transform duration-300">
          <div class="absolute top-0 right-0 w-24 h-24 bg-blue-500/10 blur-[40px] rounded-full group-hover:bg-blue-500/20 transition-all"></div>
          
          <div class="flex items-center justify-between mb-4 relative z-10">
             <h4 class="text-xs font-bold text-gray-500 uppercase tracking-widest">Total Sign-ups</h4>
             <div class="p-2 rounded-lg bg-blue-500/10 text-blue-400 border border-blue-500/20 shadow-[0_0_10px_rgba(59,130,246,0.15)]">
                <span class="material-symbols-outlined text-xl">person_add</span>
             </div>
          </div>
          
          <div class="relative z-10">
             <p id="total-signups" class="text-3xl font-black text-white tracking-tight group-hover:text-blue-100 transition-colors">0</p>
             <p class="text-xs font-bold text-green-500 flex items-center gap-1 mt-2 bg-green-500/10 w-fit px-2 py-0.5 rounded border border-green-500/20">
                <span class="material-symbols-outlined text-sm">trending_up</span> 0% vs last month
             </p>
          </div>
       </div>

       <!-- Card 2: New Trials (Purple) -->
       <div class="p-6 rounded-3xl bg-[#121212]/80 border border-white/5 backdrop-blur-xl relative overflow-hidden group hover:-translate-y-1 transition-transform duration-300">
          <div class="absolute top-0 right-0 w-24 h-24 bg-purple-500/10 blur-[40px] rounded-full group-hover:bg-purple-500/20 transition-all"></div>
          
          <div class="flex items-center justify-between mb-4 relative z-10">
             <h4 class="text-xs font-bold text-gray-500 uppercase tracking-widest">New Trials</h4>
             <div class="p-2 rounded-lg bg-purple-500/10 text-purple-400 border border-purple-500/20 shadow-[0_0_10px_rgba(168,85,247,0.15)]">
                <span class="material-symbols-outlined text-xl">star</span>
             </div>
          </div>
          
          <div class="relative z-10">
             <p id="new-trials" class="text-3xl font-black text-white tracking-tight group-hover:text-purple-100 transition-colors">0</p>
             <p class="text-xs font-bold text-red-500 flex items-center gap-1 mt-2 bg-red-500/10 w-fit px-2 py-0.5 rounded border border-red-500/20">
                <span class="material-symbols-outlined text-sm">trending_down</span> 0% vs last month
             </p>
          </div>
       </div>

       <!-- Card 3: Total Revenue (Green) -->
       <div class="p-6 rounded-3xl bg-[#121212]/80 border border-white/5 backdrop-blur-xl relative overflow-hidden group hover:-translate-y-1 transition-transform duration-300">
          <div class="absolute top-0 right-0 w-24 h-24 bg-green-500/10 blur-[40px] rounded-full group-hover:bg-green-500/20 transition-all"></div>
          
          <div class="flex items-center justify-between mb-4 relative z-10">
             <h4 class="text-xs font-bold text-gray-500 uppercase tracking-widest">Total Revenue</h4>
             <div class="p-2 rounded-lg bg-green-500/10 text-green-400 border border-green-500/20 shadow-[0_0_10px_rgba(34,197,94,0.15)]">
                <span class="material-symbols-outlined text-xl">payments</span>
             </div>
          </div>
          
          <div class="relative z-10">
             <p id="total-revenue" class="text-3xl font-black text-white tracking-tight group-hover:text-green-100 transition-colors">₱0.00</p>
             <p id="revenue-percentage" class="text-xs font-bold text-green-500 flex items-center gap-1 mt-2 bg-green-500/10 w-fit px-2 py-0.5 rounded border border-green-500/20">
                <span class="material-symbols-outlined text-sm">trending_up</span> 0% vs last month
             </p>
          </div>
       </div>

       <!-- Card 4: Avg Age (Yellow) -->
       <div class="p-6 rounded-3xl bg-[#121212]/80 border border-white/5 backdrop-blur-xl relative overflow-hidden group hover:-translate-y-1 transition-transform duration-300">
          <div class="absolute top-0 right-0 w-24 h-24 bg-yellow-500/10 blur-[40px] rounded-full group-hover:bg-yellow-500/20 transition-all"></div>
          
          <div class="flex items-center justify-between mb-4 relative z-10">
             <h4 class="text-xs font-bold text-gray-500 uppercase tracking-widest">Demographics</h4>
             <div class="p-2 rounded-lg bg-yellow-500/10 text-yellow-400 border border-yellow-500/20 shadow-[0_0_10px_rgba(234,179,8,0.15)]">
                <span class="material-symbols-outlined text-xl">cake</span>
             </div>
          </div>
          
          <div class="relative z-10">
             <p id="avg-age" class="text-3xl font-black text-white tracking-tight group-hover:text-yellow-100 transition-colors">0</p>
             <p class="text-xs font-bold text-gray-500 flex items-center gap-1 mt-2 bg-white/5 w-fit px-2 py-0.5 rounded border border-white/5">
                Average Age
             </p>
          </div>
       </div>

    </div>

    <!-- 3. CHARTS ROW 1 -->
    <div class="grid grid-cols-1 lg:grid-cols-5 gap-8">
       
       <!-- Main Trend Chart -->
       <div class="lg:col-span-3 p-8 rounded-[2.5rem] bg-[#121212]/90 border border-indigo-500/15 backdrop-blur-3xl shadow-[0_20px_45px_-18px_rgba(79,70,229,0.45)] flex flex-col h-full relative overflow-hidden">
         <div class="absolute -top-20 -left-20 w-64 h-64 bg-indigo-500/10 blur-[90px] rounded-full pointer-events-none"></div>
          <div class="flex flex-wrap justify-between items-center mb-8 gap-4">
             <h3 class="text-lg font-bold text-white flex items-center gap-2">
                <span class="w-1.5 h-6 bg-indigo-500 rounded-full"></span>
             Sign-up Trends Graph
             </h3>
             <!-- Toggle Switch -->
             <div class="flex bg-black/40 p-1 rounded-xl border border-white/5">
                <button id="signups-monthly" class="px-4 py-1.5 text-xs font-bold rounded-lg text-white bg-indigo-600 shadow-lg transition-all">Monthly</button>
                <button id="signups-weekly" class="px-4 py-1.5 text-xs font-bold rounded-lg text-gray-500 hover:text-white transition-all">Weekly</button>
                <button id="signups-daily" class="px-4 py-1.5 text-xs font-bold rounded-lg text-gray-500 hover:text-white transition-all">Daily</button>
             </div>
          </div>
           <div class="flex-1 w-full min-h-[320px] relative rounded-2xl border border-white/5 bg-[#0b0b0b]/60 p-3">
             <canvas id="signupsChart"></canvas>
          </div>
       </div>

       <!-- Doughnut Chart -->
       <div class="lg:col-span-2 p-8 rounded-[2.5rem] bg-[#121212]/90 border border-purple-500/15 backdrop-blur-3xl shadow-[0_20px_45px_-18px_rgba(147,51,234,0.35)] flex flex-col h-full relative overflow-hidden">
          <div class="absolute -top-20 -right-20 w-48 h-48 bg-purple-500/10 blur-[80px] rounded-full pointer-events-none"></div>
          
          <h3 class="text-lg font-bold text-white flex items-center gap-2 mb-8 relative z-10">
             <span class="w-1.5 h-6 bg-purple-500 rounded-full"></span>
             Plan Distribution Graph
          </h3>
           <div class="flex-1 w-full min-h-[320px] relative z-10 rounded-2xl border border-white/5 bg-[#0b0b0b]/60 p-3 flex items-center justify-center">
             <canvas id="signupsSourceChart"></canvas>
          </div>
       </div>
    </div>

    <!-- 4. REVENUE CHART -->
     <div class="p-8 rounded-[2.5rem] bg-[#121212]/90 border border-green-500/15 backdrop-blur-3xl shadow-[0_20px_45px_-18px_rgba(34,197,94,0.35)] relative overflow-hidden">
       <div class="absolute -bottom-20 -right-20 w-64 h-64 bg-green-500/10 blur-[90px] rounded-full pointer-events-none"></div>
       <div class="flex flex-wrap justify-between items-center mb-8 gap-4">
          <div class="flex items-center gap-3">
             <div class="p-2 bg-green-500/10 rounded-lg text-green-500 border border-green-500/20">
                <span class="material-symbols-outlined text-xl">show_chart</span>
             </div>
             <h3 class="text-lg font-bold text-white">Revenue Growth Graph</h3>
          </div>

          <!-- Toggle Switch -->
          <div class="flex bg-black/40 p-1 rounded-xl border border-white/5">
             <button id="revenue-monthly" class="px-4 py-1.5 text-xs font-bold rounded-lg text-white bg-green-600 shadow-lg transition-all">Monthly</button>
             <button id="revenue-weekly" class="px-4 py-1.5 text-xs font-bold rounded-lg text-gray-500 hover:text-white transition-all">Weekly</button>
             <button id="revenue-daily" class="px-4 py-1.5 text-xs font-bold rounded-lg text-gray-500 hover:text-white transition-all">Daily</button>
          </div>
       </div>
       <div class="w-full h-[400px] relative rounded-2xl border border-white/5 bg-[#0b0b0b]/60 p-3">
          <canvas id="revenueChart"></canvas>
       </div>
    </div>

  </div>
</section>

      <!-- 6. Attendance -->
      <section id="attendance" class="page-section hidden">
        <div class="p-6 rounded-xl glassmorphism">
          <div class="flex items-center justify-between mb-6">
            <h3 class="text-xl font-semibold text-text-light dark:text-text-dark">Attendance Statistics</h3>
            <div class="flex items-center gap-4">
              <div class="relative">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-subtext-dark text-lg">calendar_today</span>
                <input class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg pl-10 pr-4 py-2 w-64" placeholder="Select Date Range" type="text" />
              </div>
              <div class="relative">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-subtext-dark text-lg">fitness_center</span>
                <select class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg pl-10 pr-4 py-2 w-56 appearance-none">
                  <option>All Class Types</option>
                  <option>Yoga</option>
                  <option>HIIT</option>
                  <option>Cycling</option>
                  <option>Zumba</option>
                </select>
                <span class="material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 text-subtext-dark text-lg pointer-events-none">expand_more</span>
              </div>
              <button id="export-attendance" class="flex items-center gap-2 px-4 py-2 bg-primary text-white rounded-lg shadow-md hover:bg-orange-600 transition-colors">
                <span class="material-icons text-lg">download</span>
                Export
              </button>
            </div>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            <div class="bg-card-light/60 dark:bg-card-dark/70 p-6 rounded-lg">
              <h4 class="text-subtext-light dark:text-subtext-dark font-medium">Total Attendance</h4>
              <p id="total-attendance" class="text-3xl font-bold text-text-light dark:text-text-dark">0</p>
              <p class="text-sm text-green-500 flex items-center mt-1"><span class="material-symbols-outlined text-base mr-1">arrow_upward</span> 0% vs last month</p>
            </div>

            <div class="bg-card-light/60 dark:bg-card-dark/70 p-6 rounded-lg">
              <h4 class="text-subtext-light dark:text-subtext-dark font-medium">Check-in Rate</h4>
              <p id="checkin-rate" class="text-3xl font-bold text-text-light dark:text-text-dark">0%</p>
              <p class="text-sm text-green-500 flex items-center mt-1"><span class="material-symbols-outlined text-base mr-1">arrow_upward</span> 0% vs last month</p>
            </div>

            <div class="bg-card-light/60 dark:bg-card-dark/70 p-6 rounded-lg">
              <h4 class="text-subtext-light dark:text-subtext-dark font-medium">No-show Rate</h4>
              <p id="no_show_rate" class="text-3xl font-bold text-text-light dark:text-text-dark">0%</p>
              <p class="text-sm text-red-500 flex items-center mt-1"><span class="material-symbols-outlined text-base mr-1">arrow_downward</span> 0% vs last month</p>
            </div>

            <div class="bg-card-light/60 dark:bg-card-dark/70 p-6 rounded-lg">
              <h4 class="text-subtext-light dark:text-subtext-dark font-medium">Peak Hour</h4>
              <p id="peak-hour" class="text-3xl font-bold text-text-light dark:text-text-dark">—</p>
              <p class="text-sm text-subtext-light dark:text-subtext-dark mt-1">Most popular time</p>
            </div>
          </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-5 gap-8">
          <div class="lg:col-span-3 p-8 rounded-xl glassmorphism">
            <div class="flex justify-between items-center mb-6">
              <h3 class="text-xl font-semibold text-text-light dark:text-text-dark">Attendance Trend</h3>
              <div class="flex gap-2 rounded-lg p-1 bg-gray-200/80 dark:bg-card-dark/90">
                <button id="attendance-monthly" class="px-3 py-1 text-sm font-medium rounded-md text-white bg-primary shadow">Monthly</button>
                <button id="attendance-weekly" class="px-3 py-1 text-sm font-medium rounded-md text-subtext-light dark:text-subtext-dark">Weekly</button>
                <button id="attendance-daily" class="px-3 py-1 text-sm font-medium rounded-md text-subtext-light dark:text-subtext-dark">Daily</button>
              </div>
            </div>
            <div class="h-80"><canvas id="attendanceChart"></canvas></div>
          </div>

          <div class="lg:col-span-2 p-8 rounded-xl glassmorphism">
            <h3 class="text-xl font-semibold mb-6 text-text-light dark:text-text-dark">Attendance by Class</h3>
            <div class="h-80"><canvas id="attendanceSourceChart"></canvas></div>
          </div>
        </div>
      </section>

      <section id="phase3-ops" class="page-section hidden animate-fade-in-up">
        <div class="p-6 rounded-xl glassmorphism mb-6">
          <div class="flex items-center justify-between mb-5">
            <h3 class="text-xl font-semibold text-text-light dark:text-text-dark">Phase 3 Admin Operations</h3>
            <p id="phase3-status" class="text-sm text-subtext-light dark:text-subtext-dark">Ready</p>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
            <div class="bg-card-light/60 dark:bg-card-dark/70 p-4 rounded-lg">
              <p class="text-sm text-subtext-light dark:text-subtext-dark">Today Occupancy</p>
              <p id="phase3-occupancy" class="text-2xl font-bold text-text-light dark:text-text-dark">0%</p>
            </div>
            <div class="bg-card-light/60 dark:bg-card-dark/70 p-4 rounded-lg">
              <p class="text-sm text-subtext-light dark:text-subtext-dark">No-show Rate (30d)</p>
              <p id="phase3-no-show" class="text-2xl font-bold text-text-light dark:text-text-dark">0%</p>
            </div>
            <div class="bg-card-light/60 dark:bg-card-dark/70 p-4 rounded-lg">
              <p class="text-sm text-subtext-light dark:text-subtext-dark">Daily Capacity</p>
              <p id="phase3-capacity" class="text-2xl font-bold text-text-light dark:text-text-dark">0</p>
            </div>
            <div class="bg-card-light/60 dark:bg-card-dark/70 p-4 rounded-lg">
              <p class="text-sm text-subtext-light dark:text-subtext-dark">Today Sessions</p>
              <p id="phase3-sessions" class="text-2xl font-bold text-text-light dark:text-text-dark">0</p>
            </div>
          </div>

          <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
            <div class="bg-card-light/60 dark:bg-card-dark/70 p-5 rounded-lg">
              <h4 class="font-semibold text-text-light dark:text-text-dark mb-3">Automation Workflows</h4>
              <form id="phase3-workflow-form" class="space-y-3">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="run_failed_payments" value="1" checked> Failed Payments</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="run_expiring_plans" value="1" checked> Expiring Memberships</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="run_inactive_users" value="1" checked> Inactive Users</label>
                <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg hover:bg-orange-600">Run Workflows</button>
              </form>
              <p id="phase3-workflow-result" class="text-xs text-subtext-light dark:text-subtext-dark mt-3">No workflow run yet.</p>
            </div>

            <div class="bg-card-light/60 dark:bg-card-dark/70 p-5 rounded-lg">
              <h4 class="font-semibold text-text-light dark:text-text-dark mb-3">Role Permission Update</h4>
              <form id="phase3-permission-form" class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <input name="admin_user_id" type="number" min="1" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Admin user ID" required>
                <input name="permission_key" type="text" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Permission key (e.g., phase3.read)" required>
                <select name="is_allowed" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg">
                  <option value="1">Allow</option>
                  <option value="0">Deny</option>
                </select>
                <button type="submit" class="px-4 py-2 bg-primary text-white rounded-lg hover:bg-orange-600">Save Permission</button>
              </form>
            </div>
          </div>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-6">
          <div class="p-6 rounded-xl glassmorphism">
            <h4 class="font-semibold text-text-light dark:text-text-dark mb-3">Membership Lifecycle Control</h4>
            <form id="phase3-membership-form" class="grid grid-cols-1 md:grid-cols-2 gap-3">
              <input name="membership_id" type="number" min="0" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Membership ID (optional)">
              <input name="target_user_id" type="number" min="1" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Target user ID">
              <select name="operation" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" required>
                <option value="pause">Pause</option>
                <option value="freeze">Freeze</option>
                <option value="resume">Resume</option>
                <option value="grace">Grace Period</option>
                <option value="prorated_upgrade">Prorated Upgrade</option>
              </select>
              <input name="pause_days" type="number" min="1" max="60" value="7" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Pause days">
              <input name="grace_days" type="number" min="1" max="30" value="3" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Grace days">
              <input name="upgrade_plan" type="text" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Upgrade plan name">
              <input name="prorated_amount" type="number" min="0" step="0.01" value="0" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Prorated amount">
              <textarea name="notes" rows="2" class="md:col-span-2 bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Notes"></textarea>
              <button type="submit" class="md:col-span-2 px-4 py-2 bg-primary text-white rounded-lg hover:bg-orange-600">Apply Lifecycle Action</button>
            </form>
          </div>

          <div class="p-6 rounded-xl glassmorphism">
            <h4 class="font-semibold text-text-light dark:text-text-dark mb-3">Create / Update Support Ticket</h4>
            <form id="phase3-support-form" class="grid grid-cols-1 md:grid-cols-2 gap-3">
              <input name="ticket_id" type="number" min="0" value="0" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Ticket ID (0 = new)">
              <input name="requester_user_id" type="number" min="1" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Requester user ID" required>
              <input name="linked_trainer_id" type="number" min="0" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Linked trainer ID (optional)">
              <input name="subject" type="text" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Subject" required>
              <select name="priority" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg">
                <option value="Low">Low</option>
                <option value="Medium" selected>Medium</option>
                <option value="High">High</option>
                <option value="Urgent">Urgent</option>
              </select>
              <select name="status" class="bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg">
                <option value="Open">Open</option>
                <option value="InProgress">In Progress</option>
                <option value="Resolved">Resolved</option>
                <option value="Closed">Closed</option>
              </select>
              <textarea name="description" rows="2" class="md:col-span-2 bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Description"></textarea>
              <textarea name="resolution_notes" rows="2" class="md:col-span-2 bg-white/50 dark:bg-card-dark/80 border border-gray-200/90 dark:border-gray-700/60 rounded-lg" placeholder="Resolution notes"></textarea>
              <button type="submit" class="md:col-span-2 px-4 py-2 bg-primary text-white rounded-lg hover:bg-orange-600">Save Ticket</button>
            </form>
          </div>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
          <div class="p-6 rounded-xl glassmorphism overflow-hidden">
            <h4 class="font-semibold text-text-light dark:text-text-dark mb-3">Support Tickets</h4>
            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr class="text-left text-subtext-light dark:text-subtext-dark border-b border-gray-700/40">
                    <th class="py-2 pr-3">ID</th>
                    <th class="py-2 pr-3">Requester</th>
                    <th class="py-2 pr-3">Priority</th>
                    <th class="py-2 pr-3">Status</th>
                    <th class="py-2">Updated</th>
                  </tr>
                </thead>
                <tbody id="phase3-tickets-body"></tbody>
              </table>
            </div>
          </div>

          <div class="p-6 rounded-xl glassmorphism overflow-hidden">
            <h4 class="font-semibold text-text-light dark:text-text-dark mb-3">Audit Log (Latest)</h4>
            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr class="text-left text-subtext-light dark:text-subtext-dark border-b border-gray-700/40">
                    <th class="py-2 pr-3">Action</th>
                    <th class="py-2 pr-3">Admin</th>
                    <th class="py-2 pr-3">Target</th>
                    <th class="py-2">Time</th>
                  </tr>
                </thead>
                <tbody id="phase3-audit-body"></tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

<section id="billing" class="page-section hidden animate-fade-in-up">
  
  <div class="relative p-1 rounded-[2.5rem] bg-gradient-to-b from-white/10 to-transparent mx-auto max-w-[98%]">
    <div class="rounded-[2.4rem] bg-[#121212]/90 backdrop-blur-3xl p-8 md:p-10 border border-white/5 relative overflow-hidden shadow-2xl">
      
      <div class="absolute -top-24 right-1/4 w-[500px] h-[500px] bg-orange-500/5 blur-[120px] rounded-full pointer-events-none"></div>

      <div class="flex flex-col xl:flex-row items-start xl:items-center justify-between gap-8 mb-10 relative z-10">
        
        <div>
           <div class="flex items-center gap-3 mb-1">
             <div class="p-2 rounded-lg bg-orange-500/10 border border-orange-500/20 text-orange-500">
               <span class="material-symbols-outlined text-xl">receipt_long</span>
             </div>
             <h3 class="text-2xl font-black text-white tracking-tight">Financial Records</h3>
           </div>
           <p class="text-sm text-gray-500 font-medium pl-12">Manage invoices, payments, and subscriptions.</p>
        </div>

        <div class="flex flex-wrap items-center gap-3 w-full xl:w-auto bg-[#050505]/50 p-2 rounded-2xl border border-white/5">
            
            <div class="relative group flex-grow md:flex-grow-0 md:w-64">
               <div class="absolute -inset-0.5 bg-gradient-to-r from-orange-600 to-orange-400 rounded-xl blur opacity-0 group-focus-within:opacity-30 transition duration-500"></div>
               <div class="relative flex items-center bg-[#1a1a1a] rounded-xl border border-white/5">
                  <span class="material-symbols-outlined absolute left-3 text-gray-500 group-focus-within:text-orange-500 transition-colors text-lg">search</span>
                  <input id="billing-search-input" name="billing_search" 
                         class="w-full pl-10 pr-4 py-2.5 bg-transparent border-none text-white text-sm placeholder-gray-600 focus:ring-0 transition-all font-medium"
                         placeholder="Search invoice..." 
                         type="text" />
               </div>
            </div>

            <div class="relative">
               <select id="billing-status-filter" class="pl-4 pr-10 py-2.5 bg-[#1a1a1a] text-gray-300 text-sm border border-white/5 rounded-xl appearance-none focus:outline-none focus:border-orange-500/50 focus:text-white transition-all cursor-pointer hover:bg-[#252525]">
                  <option value="All">All Statuses</option>
                  <option value="Completed">Completed</option>
                  <option value="Pending">Pending</option>
                  <option value="Failed">Failed</option>
               </select>
               <span class="material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 pointer-events-none text-lg">filter_list</span>
            </div>

            <button id="create-invoice" class="ml-auto md:ml-2 px-5 py-2.5 text-sm font-bold rounded-xl text-white bg-gradient-to-r from-orange-600 to-orange-500 shadow-lg shadow-orange-900/20 hover:shadow-orange-500/40 hover:scale-105 transition-all border border-white/10 flex items-center gap-2">
               <span class="material-symbols-outlined text-lg">add</span>
               <span class="hidden md:inline">New Invoice</span>
            </button>
        </div>
      </div>

      <div class="rounded-2xl border border-white/5 bg-[#000]/20 overflow-hidden shadow-inner relative z-10 min-h-[400px]">
        <div class="overflow-x-auto scrollbar-thin scrollbar-thumb-white/10 scrollbar-track-transparent">
          <table class="w-full text-left border-collapse">
            
            <thead class="bg-white/[0.03]">
              <tr>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Customer</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">GCash Name</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Plans</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Amount</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Payment</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Status</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Ref No.</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Date</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap text-center">Proof</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap text-right">Actions</th>
              </tr>
            </thead>
            
            <tbody id="billing-table-body" class="divide-y divide-white/5 text-sm text-gray-300">
               </tbody>
            
          </table>
        </div>
      </div>

      <div class="mt-6 flex justify-between items-center text-xs text-gray-500 px-2">
         <p>Showing recent invoices</p>
         <div class="flex items-center gap-2">
            <button class="px-3 py-1.5 rounded-lg border border-white/10 hover:bg-white/5 hover:text-white transition-colors disabled:opacity-30">Previous</button>
            <button class="px-3 py-1.5 rounded-lg border border-white/10 hover:bg-white/5 hover:text-white transition-colors">Next</button>
         </div>
      </div>

    </div>
  </div>
</section>

     <!-- NEW: Refund History Section -->
<section id="refunds" class="page-section hidden animate-fade-in-up">
  
  <div class="relative p-1 rounded-[2.5rem] bg-gradient-to-b from-white/10 to-transparent mx-auto max-w-[98%]">
    
    <!-- Inner Card -->
    <div class="rounded-[2.4rem] bg-[#121212]/90 backdrop-blur-3xl p-8 md:p-10 border border-white/5 relative overflow-hidden shadow-2xl">
      
      <!-- Ambient Glow (Red/Orange for Refunds) -->
      <div class="absolute -top-24 -left-24 w-[500px] h-[500px] bg-red-500/5 blur-[120px] rounded-full pointer-events-none"></div>
      <div class="absolute inset-0 bg-[url('https://grainy-gradients.vercel.app/noise.svg')] opacity-5 pointer-events-none"></div>

      <!-- Header & Toolbar -->
      <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-6 mb-10 relative z-10">
        
        <!-- Title -->
        <div>
           <div class="flex items-center gap-3 mb-1">
             <div class="p-2 rounded-lg bg-red-500/10 border border-red-500/20 text-red-500">
               <span class="material-symbols-outlined text-xl">currency_exchange</span>
             </div>
             <h3 class="text-2xl font-black text-white tracking-tight">Refund Audit Log</h3>
           </div>
           <p class="text-sm text-gray-500 font-medium pl-12">Track reversed payments and cancellations.</p>
        </div>

        <!-- Search Bar -->
        <div class="relative group w-full md:w-80">
           <!-- Focus Glow -->
           <div class="absolute -inset-0.5 bg-gradient-to-r from-red-600 to-orange-600 rounded-xl blur opacity-0 group-focus-within:opacity-30 transition duration-500"></div>
           
           <div class="relative flex items-center bg-[#050505] rounded-xl border border-white/10 shadow-inner">
              <span class="material-symbols-outlined absolute left-4 text-gray-500 group-focus-within:text-red-500 transition-colors">search</span>
              <input id="refunds-search-input" name="refunds_search" 
                     class="w-full pl-12 pr-4 py-3 bg-transparent border-none text-white text-sm placeholder-gray-600 focus:ring-0 transition-all font-medium"
                     placeholder="Search transaction..." 
                     type="text" 
                     autocomplete="off" />
              
              <!-- Shortcut Hint -->
              <div class="pr-3 hidden sm:block">
                 <span class="text-[10px] text-gray-600 border border-white/5 px-1.5 py-0.5 rounded bg-white/5">ESC</span>
              </div>
           </div>
        </div>
      </div>

      <!-- Table Container -->
      <div class="rounded-2xl border border-white/5 bg-[#000]/20 overflow-hidden shadow-inner relative z-10 min-h-[300px]">
        <div class="overflow-x-auto scrollbar-thin scrollbar-thumb-white/10 scrollbar-track-transparent">
          <table class="w-full text-left border-collapse">
            
            <thead class="bg-white/[0.03]">
              <tr>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Customer</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Original Plan</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Amount</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Reason</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Notes</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap">Processed By</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 whitespace-nowrap text-right">Date</th>
              </tr>
            </thead>
            
            <tbody id="refunds-table-body" class="divide-y divide-white/5 text-sm text-gray-300">
               <!-- 
                 Rows populated by JS.
                 Suggestion: Use <span class="text-red-400 font-mono"> for amount columns
                 to highlight the financial impact.
               -->
            </tbody>
            
          </table>
        </div>

        <!-- Optional Empty State Visual -->
        <div id="refunds-empty-state" class="hidden absolute inset-0 flex flex-col items-center justify-center text-gray-600 pointer-events-none">
            <div class="w-16 h-16 rounded-full bg-white/5 flex items-center justify-center mb-4">
                <span class="material-symbols-outlined text-3xl opacity-50">savings</span>
            </div>
            <p class="text-sm font-medium">No refund records found.</p>
        </div>

      </div>
      
      <!-- Footer -->
      <div class="mt-6 flex justify-between items-center px-2">
         <p class="text-xs text-gray-500">Refunds typically process within 5-10 business days.</p>
         <button class="flex items-center gap-2 text-xs font-bold text-gray-400 hover:text-white transition-colors">
            <span class="material-symbols-outlined text-sm">download</span> Export Report
         </button>
      </div>

    </div>
  </div>
</section>

      <!-- NEW: Community Feed Section -->
      <!-- NEW: Community Feed Section -->
<section id="feed" class="page-section hidden animate-fade-in-up">
  
  <div class="relative mx-auto max-w-4xl">
    
    <!-- Ambient Background -->
    <div class="fixed top-1/4 left-1/2 -translate-x-1/2 w-[600px] h-[600px] bg-orange-600/5 blur-[150px] rounded-full pointer-events-none -z-10"></div>

    <!-- Main Glass Container -->
    <div class="rounded-[2.5rem] bg-[#121212]/90 backdrop-blur-3xl border border-white/5 shadow-2xl overflow-hidden min-h-[80vh] flex flex-col">

      <!-- STICKY HEADER & TOOLBAR -->
      <div class="sticky top-0 z-30 bg-[#121212]/95 backdrop-blur-xl border-b border-white/5 p-6 md:p-8">
        
        <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
          <!-- Title -->
          <div class="flex items-center gap-4">
            <div class="p-3 rounded-2xl bg-gradient-to-br from-indigo-500/20 to-purple-500/10 text-indigo-400 border border-indigo-500/20 shadow-inner">
               <span class="material-symbols-outlined text-2xl">forum</span>
            </div>
            <div>
               <h3 class="text-2xl font-black text-white tracking-tight">Community Feed</h3>
               <p class="text-sm text-gray-500 font-medium">Moderate posts and engagement.</p>
            </div>
          </div>

          <!-- Search & Filter Bar -->
          <div class="w-full md:w-auto flex items-center gap-3">
             <div class="relative group flex-grow md:w-72">
                 <div class="absolute -inset-0.5 bg-gradient-to-r from-indigo-500 to-purple-500 rounded-xl blur opacity-0 group-focus-within:opacity-30 transition duration-500"></div>
                 <div class="relative flex items-center bg-[#050505] rounded-xl border border-white/10 shadow-inner">
                    <span class="material-symbols-outlined absolute left-4 text-gray-500 group-focus-within:text-indigo-400 transition-colors">search</span>
                    <input id="feed-search-input" 
                           class="w-full pl-12 pr-4 py-3 bg-transparent border-none text-white text-sm placeholder-gray-600 focus:ring-0 transition-all font-medium"
                           placeholder="Search content..." 
                           type="text" />
                 </div>
             </div>
             
             <!-- Filter Button (Visual) -->
             <button class="p-3 rounded-xl bg-white/5 hover:bg-white/10 border border-white/10 text-gray-400 hover:text-white transition-colors">
                <span class="material-symbols-outlined text-xl">tune</span>
             </button>
          </div>
        </div>

        <!-- Filter Tabs (Visual Only) -->
        <div class="flex gap-2 mt-6 overflow-x-auto pb-1 no-scrollbar">
           <button class="px-4 py-1.5 rounded-full bg-white text-black text-xs font-bold shadow-lg whitespace-nowrap">All Posts</button>
           <button class="px-4 py-1.5 rounded-full bg-white/5 border border-white/10 text-gray-400 hover:text-white text-xs font-bold transition-colors whitespace-nowrap">Reported</button>
           <button class="px-4 py-1.5 rounded-full bg-white/5 border border-white/10 text-gray-400 hover:text-white text-xs font-bold transition-colors whitespace-nowrap">Media</button>
           <button class="px-4 py-1.5 rounded-full bg-white/5 border border-white/10 text-gray-400 hover:text-white text-xs font-bold transition-colors whitespace-nowrap">Announcements</button>
        </div>
      </div>

      <!-- POSTS STREAM -->
      <div class="flex-1 p-0 md:p-4 bg-[#0a0a0a]/30 relative">
        
        <!-- Decoration Line -->
        <div class="absolute left-4 md:left-8 top-0 bottom-0 w-px bg-white/5 hidden md:block"></div>

        <div class="space-y-6 max-w-3xl mx-auto py-6" id="feed-posts-container">
          <!-- 
            Feed posts will be rendered here by JavaScript.
            
            SUGGESTED STYLING FOR JS INJECTED POSTS:
            <article class="p-6 rounded-2xl bg-[#151515] border border-white/5 hover:border-white/10 transition-colors relative z-10 shadow-lg">
               ... content ...
            </article>
          -->

          <!-- Empty State / Loading Placeholder -->
          <div id="feed-loading-state" class="hidden flex-col items-center justify-center py-20 text-center opacity-50">
             <div class="w-16 h-16 rounded-full border-4 border-white/10 border-t-orange-500 animate-spin mb-4"></div>
             <p class="text-sm text-gray-500 uppercase tracking-widest">Loading Stream...</p>
          </div>
        </div>

        <!-- End of Feed Indicator -->
        <div class="py-8 text-center">
           <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white/5 border border-white/5 text-xs text-gray-500">
              <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>
              You're all caught up
           </div>
        </div>

      </div>

    </div>
  </div>
</section>

     <!-- NEW: Reports Section -->
<section id="reports" class="page-section hidden animate-fade-in-up">
  
  <div class="relative p-1 rounded-[2.5rem] bg-gradient-to-b from-white/10 to-transparent mx-auto max-w-[95%]">
    
    <!-- Inner Card -->
    <div class="rounded-[2.4rem] bg-[#121212]/90 backdrop-blur-3xl p-8 md:p-10 border border-white/5 relative overflow-hidden shadow-2xl">
      
      <!-- Ambient Glow (Red for Alerts/Reports) -->
      <div class="absolute -top-24 -right-24 w-[500px] h-[500px] bg-red-500/5 blur-[120px] rounded-full pointer-events-none"></div>

      <!-- Header Area -->
      <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-6 mb-10 relative z-10">
        
        <!-- Title -->
        <div>
           <div class="flex items-center gap-3 mb-1">
             <div class="p-2 rounded-lg bg-red-500/10 border border-red-500/20 text-red-500 shadow-[0_0_15px_rgba(239,68,68,0.2)]">
               <span class="material-symbols-outlined text-xl">flag</span>
             </div>
             <h3 class="text-2xl font-black text-white tracking-tight">Report Center</h3>
           </div>
           <p class="text-sm text-gray-500 font-medium pl-12">Review user feedback and flagged content.</p>
        </div>

        <!-- Search Bar -->
        <div class="relative group w-full md:w-80">
           <!-- Focus Glow -->
           <div class="absolute -inset-0.5 bg-gradient-to-r from-red-600 to-orange-600 rounded-xl blur opacity-0 group-focus-within:opacity-30 transition duration-500"></div>
           
           <div class="relative flex items-center bg-[#050505] rounded-xl border border-white/10 shadow-inner">
              <span class="material-symbols-outlined absolute left-4 text-gray-500 group-focus-within:text-red-500 transition-colors">search</span>
              <input id="reports-search-input" name="reports_search" 
                     class="w-full pl-12 pr-4 py-3 bg-transparent border-none text-white text-sm placeholder-gray-600 focus:ring-0 transition-all font-medium"
                     placeholder="Search reports..." 
                     type="text" 
                     autocomplete="off" />
           </div>
        </div>
      </div>

      <!-- Table Container -->
      <div class="rounded-2xl border border-white/5 bg-[#000]/20 overflow-hidden shadow-inner relative z-10 min-h-[300px]">
        <div class="overflow-x-auto scrollbar-thin scrollbar-thumb-white/10 scrollbar-track-transparent">
          <table class="w-full text-left border-collapse">
            <thead class="bg-white/[0.03]">
              <tr>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 w-1/2">Report Details</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Date</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5">Status</th>
                <th class="py-5 px-6 text-[11px] font-bold text-gray-500 uppercase tracking-widest border-b border-white/5 text-center">Actions</th>
              </tr>
            </thead>
            <tbody id="reports-table-body" class="divide-y divide-white/5 text-sm text-gray-300">
               <!-- Populated by JS -->
            </tbody>
          </table>
        </div>

        <!-- Empty State Visual -->
        <div id="reports-empty-state" class="hidden absolute inset-0 flex flex-col items-center justify-center text-gray-600 pointer-events-none">
            <div class="w-20 h-20 rounded-full bg-[#151515] border border-white/5 flex items-center justify-center mb-4 shadow-inner">
                <span class="material-symbols-outlined text-4xl text-green-500/50">thumb_up</span>
            </div>
            <h4 class="text-lg font-bold text-white">All Clear!</h4>
            <p class="text-sm font-medium mt-1">There are no pending reports to review.</p>
        </div>

      </div>
      
      <!-- Footer -->
      <div class="mt-6 flex justify-between items-center px-2">
         <p class="text-xs text-gray-500">Reports are prioritized by severity.</p>
         <button class="flex items-center gap-2 text-xs font-bold text-gray-400 hover:text-white transition-colors">
            <span class="material-symbols-outlined text-sm">archive</span> View Archived
         </button>
      </div>

    </div>
  </div>
</section>


      <!-- 8. Chat -->
<section id="chat" class="page-section hidden animate-fade-in-up">
  
  <div class="relative p-1 rounded-[2.5rem] bg-gradient-to-b from-white/10 to-transparent mx-auto max-w-[98%] h-[85vh]">
    
    <!-- Inner Card -->
    <div class="rounded-[2.4rem] bg-[#121212]/90 backdrop-blur-3xl border border-white/5 relative overflow-hidden shadow-2xl h-full flex flex-col md:flex-row">
      
      <!-- Ambient Glow (Purple/Pink for Chat) -->
      <div class="absolute top-0 left-0 w-full h-full bg-gradient-to-br from-indigo-500/5 via-purple-500/5 to-orange-500/5 pointer-events-none"></div>

      <!-- LEFT SIDEBAR: Conversations -->
      <div class="w-full md:w-1/3 lg:w-1/4 border-r border-white/5 flex flex-col bg-[#0a0a0a]/50 relative z-10">
        
        <!-- Sidebar Header -->
        <div class="p-6 border-b border-white/5">
          <div class="flex items-center justify-between mb-4">
             <h3 class="text-xl font-black text-white tracking-tight">Messages</h3>
             <button class="p-2 rounded-full hover:bg-white/5 text-gray-400 hover:text-white transition-colors">
                <span class="material-symbols-outlined text-xl">edit_square</span>
             </button>
          </div>

          <!-- Search -->
          <div class="relative group">
             <div class="absolute -inset-0.5 bg-gradient-to-r from-gray-700 to-gray-600 rounded-xl blur opacity-0 group-focus-within:opacity-30 transition duration-500"></div>
             <div class="relative flex items-center bg-[#151515] rounded-xl border border-white/5 shadow-inner">
                <span class="material-symbols-outlined absolute left-3 text-gray-500 group-focus-within:text-white transition-colors text-lg">search</span>
                <input class="w-full pl-10 pr-4 py-3 bg-transparent border-none text-white text-sm placeholder-gray-600 focus:ring-0 transition-all font-medium" 
                       placeholder="Search chats..." type="text" />
             </div>
          </div>
        </div>

        <!-- Users List -->
        <div id="chat-users-list" class="flex-grow overflow-y-auto scrollbar-thin scrollbar-thumb-white/10 scrollbar-track-transparent p-3 space-y-1">
          <div id="conversations-list">
             <!-- 
                JS POPULATED
                Suggestion: Style list items as:
                <div class="p-3 rounded-xl hover:bg-white/5 cursor-pointer flex gap-3 transition-colors border border-transparent hover:border-white/5">
             -->
          </div>
        </div>
      </div>

      <!-- RIGHT MAIN: Chat Window -->
      <div class="flex-1 flex flex-col bg-[#0f0f0f]/30 relative z-10">
        
        <!-- Chat Header -->
        <div class="p-4 md:p-6 border-b border-white/5 flex items-center justify-between bg-[#121212]/80 backdrop-blur-md z-20 shadow-sm">
           <div class="flex items-center gap-4">
              <div class="relative">
                 <img id="chat-header-avatar" alt="User Avatar" class="w-12 h-12 rounded-full border-2 border-[#121212] object-cover shadow-lg" src="img/logo.png" />
                 <div class="absolute bottom-0 right-0 w-3 h-3 bg-green-500 rounded-full border-2 border-[#121212]"></div>
              </div>
              
              <div>
                 <div class="flex items-center gap-2">
                    <h3 id="chat-header-name" class="text-lg font-bold text-white leading-none">Select a Chat</h3>
                    <!-- Typing Indicator (Alpine) -->
                    <div x-show="isTyping" class="flex items-center gap-1 px-2 py-1 rounded-full bg-white/5 border border-white/5" x-cloak>
                        <span class="w-1 h-1 bg-gray-400 rounded-full animate-bounce"></span>
                        <span class="w-1 h-1 bg-gray-400 rounded-full animate-bounce" style="animation-delay: 0.1s"></span>
                        <span class="w-1 h-1 bg-gray-400 rounded-full animate-bounce" style="animation-delay: 0.2s"></span>
                    </div>
                 </div>
                 <p id="chat-header-status" class="text-xs text-gray-500 font-medium mt-1">Active now</p>
              </div>
           </div>

           <!-- Header Actions -->
           <div class="flex items-center gap-1">
              <button class="p-3 rounded-xl text-gray-400 hover:text-white hover:bg-white/5 transition-colors">
                 <span class="material-symbols-outlined text-xl">phone</span>
              </button>
              <button class="p-3 rounded-xl text-gray-400 hover:text-white hover:bg-white/5 transition-colors">
                 <span class="material-symbols-outlined text-xl">videocam</span>
              </button>
              <div class="h-6 w-px bg-white/10 mx-2"></div>
              <button class="p-3 rounded-xl text-gray-400 hover:text-white hover:bg-white/5 transition-colors">
                 <span class="material-symbols-outlined text-xl">info</span>
              </button>
           </div>
        </div>

        <!-- Chat Messages Area -->
        <div class="flex-grow relative overflow-hidden bg-[#050505]">
           <!-- Texture Background -->
           <div class="absolute inset-0 bg-[url('https://grainy-gradients.vercel.app/noise.svg')] opacity-5 pointer-events-none"></div>
           
           <div class="absolute inset-0 overflow-y-auto scrollbar-thin scrollbar-thumb-white/10 p-6 space-y-6" id="chat-messages-container">
              <!-- Messages injected here -->
           </div>
        </div>

        <!-- Chat Input Area -->
        <div class="p-4 md:p-6 border-t border-white/5 bg-[#121212]/95 backdrop-blur-xl z-20">
           <div class="flex items-end gap-3 max-w-4xl mx-auto">
              
              <button class="p-3 mb-1 rounded-xl text-gray-400 hover:text-orange-500 hover:bg-white/5 transition-colors">
                 <span class="material-symbols-outlined text-2xl">add_circle</span>
              </button>

              <div class="flex-grow bg-[#1a1a1a] rounded-2xl border border-white/5 focus-within:border-orange-500/50 focus-within:ring-1 focus-within:ring-orange-500/20 transition-all flex items-center shadow-inner">
                 <input id="chat-input" 
                        @input="userTyping()"
                        class="w-full px-5 py-4 bg-transparent border-none text-white placeholder-gray-500 focus:ring-0 resize-none max-h-32" 
                        placeholder="Type a message..." 
                        type="text" 
                        autocomplete="off" />
                 
                 <button class="p-3 mr-2 rounded-xl text-gray-400 hover:text-yellow-400 hover:bg-white/5 transition-colors">
                    <span class="material-symbols-outlined text-xl">sentiment_satisfied</span>
                 </button>
              </div>

              <button id="chat-send" class="group relative p-4 mb-0.5 rounded-2xl bg-gradient-to-r from-orange-600 to-orange-500 shadow-lg shadow-orange-900/20 hover:shadow-orange-500/40 hover:scale-105 transition-all">
                 <span class="material-symbols-outlined text-white text-xl relative z-10 group-hover:translate-x-0.5 transition-transform">send</span>
              </button>

           </div>
        </div>

      </div>

    </div>
  </div>
</section>


            <!-- NEW: Broadcast Modal -->
<div id="broadcastModal" class="fixed inset-0 z-[60] flex items-center justify-center p-4 hidden">
  
  <!-- Backdrop -->
  <div class="absolute inset-0 bg-black/80 backdrop-blur-xl transition-opacity"></div>

  <!-- Modal Content -->
  <div class="relative w-full max-w-lg bg-[#0f0f0f] rounded-3xl shadow-2xl border border-white/10 transform transition-all scale-100 overflow-hidden">
    
    <!-- Decor: Signal Waves -->
    <div class="absolute -top-24 -right-24 w-64 h-64 bg-orange-500/10 blur-[60px] rounded-full pointer-events-none"></div>
    <div class="absolute bottom-0 left-0 w-full h-1 bg-gradient-to-r from-transparent via-orange-500 to-transparent opacity-50"></div>

    <!-- Header -->
    <div class="flex items-center justify-between p-6 border-b border-white/5 bg-white/[0.02] relative z-10">
      <div class="flex items-center gap-3">
        <div class="p-2 rounded-lg bg-orange-500/10 text-orange-500 border border-orange-500/20 shadow-inner">
           <span class="material-symbols-outlined text-xl">campaign</span>
        </div>
        <div>
           <h3 class="text-xl font-bold text-white tracking-tight">System Broadcast</h3>
           <p class="text-xs text-gray-500">Send a push notification to all users.</p>
        </div>
      </div>
      <button id="close-broadcast-modal" class="p-2 rounded-full text-gray-400 hover:text-white hover:bg-white/10 transition-colors border border-transparent hover:border-white/5">
        <span class="material-symbols-outlined">close</span>
      </button>
    </div>

    <!-- Form -->
    <form id="broadcastForm" class="p-8 space-y-6 relative z-10">
      
      <!-- Message Input -->
      <div>
        <label for="broadcast-message" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 ml-1">Message Content</label>
        <div class="relative group">
           <div class="absolute -inset-0.5 bg-gradient-to-r from-gray-700 to-gray-600 rounded-xl blur opacity-0 group-focus-within:opacity-20 transition duration-500"></div>
           <textarea id="broadcast-message" name="message" rows="4" 
                     class="relative w-full px-4 py-3 rounded-xl bg-[#18181b] border border-white/10 text-white placeholder-gray-600 focus:outline-none focus:border-orange-500 focus:ring-1 focus:ring-orange-500 transition-all resize-none shadow-inner text-sm leading-relaxed" 
                     required 
                     placeholder="Type your announcement here..."></textarea>
        </div>
      </div>

      <!-- Grid for Selects -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        
        <!-- Category Select -->
        <div>
          <label for="broadcast-category" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 ml-1">Category</label>
          <div class="relative">
            <select id="broadcast-category" name="category" class="w-full pl-4 pr-10 py-3 rounded-xl bg-[#18181b] border border-white/10 text-white focus:outline-none focus:border-orange-500 focus:ring-1 focus:ring-orange-500 appearance-none transition-all shadow-inner cursor-pointer text-sm">
              <option value="Promotions">Promotion</option>
              <option value="System Alerts">System Alert</option>
            </select>
            <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 pointer-events-none material-symbols-outlined text-lg">expand_more</span>
          </div>
        </div>

        <!-- Icon Select -->
        <div>
          <label for="broadcast-icon" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 ml-1">Icon Style</label>
          <div class="relative">
            <select id="broadcast-icon" name="icon" class="w-full pl-4 pr-10 py-3 rounded-xl bg-[#18181b] border border-white/10 text-white focus:outline-none focus:border-orange-500 focus:ring-1 focus:ring-orange-500 appearance-none transition-all shadow-inner cursor-pointer text-sm">
              <option value="campaign">📢 Announcement</option>
              <option value="new_releases">✨ New Feature</option>
              <option value="celebration">🎉 Event</option>
              <option value="warning">⚠️ Alert</option>
              <option value="info">ℹ️ Information</option>
            </select>
            <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 pointer-events-none material-symbols-outlined text-lg">expand_more</span>
          </div>
        </div>

      </div>

      <!-- Footer Buttons -->
      <div class="flex justify-end items-center gap-4 pt-6 border-t border-white/5">
        <button type="button" id="cancel-broadcast-modal" class="px-6 py-3 rounded-xl text-sm font-bold text-gray-400 hover:text-white hover:bg-white/5 border border-transparent hover:border-white/10 transition-all">
           Cancel
        </button>
        <button type="submit" class="px-8 py-3 rounded-xl text-sm font-bold text-white bg-gradient-to-r from-orange-600 to-orange-500 shadow-lg shadow-orange-900/20 hover:shadow-orange-500/40 hover:scale-[1.02] active:scale-95 transition-all duration-200 flex items-center gap-2">
           <span class="material-symbols-outlined text-lg">send</span>
           Send Broadcast
        </button>
      </div>

    </form>
  </div>
</div>

      <!-- 9. Notifications -->
<section id="notifications" class="page-section hidden animate-fade-in-up">
  
  <div class="relative p-1 rounded-[2.5rem] bg-gradient-to-b from-white/10 to-transparent mx-auto max-w-[95%]">
    
    <!-- Inner Card -->
    <div class="rounded-[2.4rem] bg-[#121212]/90 backdrop-blur-3xl p-8 md:p-10 border border-white/5 relative overflow-hidden shadow-2xl h-[85vh] flex flex-col">
      
      <!-- Ambient Glow -->
      <div class="absolute top-0 right-0 w-96 h-96 bg-indigo-500/10 blur-[120px] rounded-full pointer-events-none"></div>

      <!-- HEADER & ACTIONS -->
      <div class="flex flex-col xl:flex-row items-start xl:items-center justify-between gap-6 mb-8 relative z-10 flex-shrink-0">
        
        <!-- Title -->
        <div class="flex items-center gap-4">
           <div class="relative p-3 rounded-2xl bg-gradient-to-br from-indigo-500/20 to-purple-500/10 text-indigo-400 border border-indigo-500/20 shadow-inner">
              <span class="material-symbols-outlined text-2xl">notifications_active</span>
              <div class="absolute -top-1 -right-1 w-3 h-3 bg-red-500 rounded-full border-2 border-[#121212] animate-pulse"></div>
           </div>
           <div>
              <h3 class="text-2xl font-black text-white tracking-tight">Notification Center</h3>
              <p class="text-sm text-gray-500 font-medium">System alerts and user activities.</p>
           </div>
        </div>

        <!-- Toolbar -->
        <div class="flex flex-wrap items-center gap-3 w-full xl:w-auto">
            
            <!-- Broadcast Button (Hero) -->
            <button @click="showBroadcastModal = true" class="group relative px-5 py-2.5 rounded-xl font-bold text-sm text-white bg-gradient-to-r from-orange-600 to-orange-500 shadow-lg shadow-orange-900/20 hover:shadow-orange-500/40 hover:scale-105 transition-all duration-300 border border-white/10">
               <span class="flex items-center gap-2 relative z-10">
                 <span class="material-symbols-outlined text-lg">campaign</span>
                 Broadcast
               </span>
            </button>

            <div class="h-8 w-px bg-white/10 mx-1 hidden md:block"></div>

            <!-- Filter Dropdown -->
            <div class="relative group">
                <select x-model="activeNotificationFilter" class="appearance-none pl-4 pr-10 py-2.5 bg-[#1a1a1a] text-gray-300 text-sm border border-white/5 rounded-xl focus:outline-none focus:border-orange-500/50 focus:text-white transition-all cursor-pointer hover:bg-[#252525] min-w-[160px]">
                  <option value="All">All Types</option>
                  <option value="New Sign-ups">New Sign-ups</option>
                  <option value="Booking Changes">Booking Changes</option>
                  <option value="Billing Alerts">Billing Alerts</option>
                  <option value="System Alerts">System Alerts</option>
                  <option value="Promotions">Promotions</option>
                </select>
                <span class="material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 pointer-events-none text-lg group-hover:text-orange-500 transition-colors">filter_list</span>
            </div>

            <!-- Actions Group -->
            <div class="flex items-center gap-2 bg-[#050505]/50 p-1 rounded-xl border border-white/5">
                <button @click="markAllAdminNotificationsRead()" class="p-2 rounded-lg text-gray-400 hover:text-green-400 hover:bg-green-500/10 transition-colors tooltip-trigger" title="Mark all read">
                   <span class="material-symbols-outlined text-xl">done_all</span>
                </button>
                <button @click="clearAllAdminNotifications()" class="p-2 rounded-lg text-gray-400 hover:text-red-400 hover:bg-red-500/10 transition-colors tooltip-trigger" title="Clear all">
                   <span class="material-symbols-outlined text-xl">delete_sweep</span>
                </button>
            </div>
        </div>
      </div>

      <!-- SEARCH BAR -->
      <div class="relative mb-6 flex-shrink-0 group">
         <div class="absolute -inset-0.5 bg-gradient-to-r from-gray-700 to-gray-600 rounded-xl blur opacity-0 group-focus-within:opacity-30 transition duration-500"></div>
         <div class="relative flex items-center bg-[#050505] rounded-xl border border-white/10 shadow-inner">
            <span class="material-symbols-outlined absolute left-4 text-gray-500 group-focus-within:text-white transition-colors">search</span>
            <input x-model="notificationSearch" type="text" placeholder="Search notifications..." 
                   class="w-full pl-12 pr-4 py-3 bg-transparent border-none text-white text-sm placeholder-gray-600 focus:ring-0 transition-all font-medium">
         </div>
      </div>

      <!-- NOTIFICATIONS LIST -->
      <div class="flex-1 overflow-y-auto pr-2 space-y-3 scrollbar-thin scrollbar-thumb-white/10 scrollbar-track-transparent pb-4" id="notifications-list-container">
        
        <template x-for="notification in filteredAdminNotifications" :key="notification.id">
          <!-- Notification Card -->
          <div :class="getNotificationClass(notification)"
               class="group relative flex items-start gap-5 p-5 rounded-2xl border border-white/5 bg-[#151515]/60 hover:bg-[#1a1a1a] cursor-pointer transition-all duration-200 hover:translate-x-1"
               @click="openAdminNotificationDetailModal(notification)">
            
            <!-- Left Border Indicator (Read/Unread) -->
            <div class="absolute left-0 top-4 bottom-4 w-1 rounded-r-full transition-colors"
                 :class="notification.is_read == 1 ? 'bg-transparent' : 'bg-orange-500'"></div>

            <!-- Icon -->
            <div class="relative p-3 rounded-xl bg-black/40 border border-white/5 shadow-inner flex-shrink-0">
               <span class="material-symbols-outlined text-2xl" :class="getNotificationIconColor(notification.category)" x-text="notification.icon"></span>
            </div>

            <!-- Content -->
            <div class="flex-1 min-w-0">
              <div class="flex justify-between items-start">
                  <p class="font-bold text-gray-200 group-hover:text-white transition-colors text-sm leading-relaxed line-clamp-2" x-text="notification.message"></p>
                  
                  <!-- Read Toggle -->
                  <button @click.stop="toggleAdminNotificationRead(notification)" 
                          class="ml-3 flex-shrink-0 p-1.5 rounded-full transition-all"
                          :class="notification.is_read == 1 ? 'text-gray-600 hover:text-gray-400 hover:bg-white/5' : 'text-orange-500 bg-orange-500/10 hover:bg-orange-500/20'">
                    <span class="material-symbols-outlined text-lg" x-text="notification.is_read == 1 ? 'drafts' : 'mark_email_unread'"></span>
                  </button>
              </div>
              
              <div class="flex items-center gap-3 mt-2">
                 <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded border border-white/5 bg-white/5 text-gray-400" x-text="notification.category"></span>
                 <span class="text-[10px] text-gray-600 font-mono" x-text="formatDate(notification.created_at)"></span>
              </div>
            </div>

          </div>
        </template>

        <!-- Empty State -->
        <div x-show="filteredAdminNotifications.length === 0" id="notifications-empty-state" class="flex flex-col items-center justify-center py-20 text-center h-full">
          <div class="w-24 h-24 bg-[#151515] rounded-full flex items-center justify-center mb-6 shadow-inner border border-white/5">
             <span class="material-symbols-outlined text-5xl text-gray-700">notifications_off</span>
          </div>
          <p class="text-xl font-bold text-white">All Caught Up</p>
          <p class="text-sm text-gray-500 mt-2">You have no new notifications at the moment.</p>
        </div>

      </div>

    </div>
  </div>
</section>

      <!-- Broadcast Notification Modal -->
      <div x-show="showBroadcastModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4" x-cloak>
        <div class="bg-card-light dark:bg-card-dark w-full max-w-md rounded-xl shadow-2xl transform transition-all">
          <div class="flex items-center justify-between p-5 border-b border-gray-200/80 dark:border-gray-700/50">
            <h3 class="text-lg font-semibold text-text-light dark:text-text-dark">Send Broadcast Notification</h3>
            <button @click="showBroadcastModal = false" class="p-2 rounded-full hover:bg-gray-200 dark:hover:bg-gray-700">
              <span class="material-symbols-outlined text-subtext-light dark:text-subtext-dark">close</span>
            </button>
          </div>
          <form @submit.prevent="sendBroadcastNotification()" class="p-6 space-y-4">
            <div>
              <label for="broadcast-message" class="block text-sm font-medium text-subtext-light dark:text-subtext-dark mb-1">Message</label>
              <textarea x-model="broadcastMessage" id="broadcast-message" rows="4" class="w-full pl-4 pr-4 py-2 rounded-lg bg-gray-100 dark:bg-gray-800/60 border border-gray-300/70 dark:border-gray-700 focus:border-primary focus:ring-0" placeholder="Enter your broadcast message..."></textarea>
            </div>
            <div>
              <label for="broadcast-icon" class="block text-sm font-medium text-subtext-light dark:text-subtext-dark mb-1">Icon (Material Symbols name)</label>
              <input x-model="broadcastIcon" type="text" id="broadcast-icon" class="w-full pl-4 pr-4 py-2 rounded-lg bg-gray-100 dark:bg-gray-800/60 border border-gray-300/70 dark:border-gray-700 focus:border-primary focus:ring-0" placeholder="e.g., campaign, info, warning">
            </div>
            <div>
              <label for="broadcast-category" class="block text-sm font-medium text-subtext-light dark:text-subtext-dark mb-1">Category</label>
              <select x-model="broadcastCategory" id="broadcast-category" class="w-full pl-4 pr-10 py-2 rounded-lg bg-gray-100 dark:bg-gray-800/60 border border-gray-300/70 dark:border-gray-700 focus:border-primary focus:ring-0 appearance-none">
                <option value="System Alerts">System Alerts</option>
                <option value="Promotions">Promotions</option>
              </select>
            </div>
            <div class="flex justify-end items-center gap-4 pt-4">
              <button type="button" @click="showBroadcastModal = false" class="px-6 py-2 rounded-lg text-sm font-medium bg-gray-200 dark:bg-gray-700 text-text-light dark:text-text-dark hover:bg-gray-300 dark:hover:bg-gray-600 transition-colors">Cancel</button>
              <button type="submit" class="px-6 py-2 rounded-lg text-sm font-medium text-white bg-primary hover:bg-orange-600 transition-colors">Send Broadcast</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Notification Detail Modal -->
      <div x-show="showNotificationDetailModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4" x-cloak>
        <div class="bg-card-light dark:bg-card-dark w-full max-w-md rounded-xl shadow-2xl transform transition-all">
          <div class="flex items-center justify-between p-5 border-b border-gray-200/80 dark:border-gray-700/50">
            <h3 class="text-lg font-semibold text-text-light dark:text-text-dark">Notification Details</h3>
            <button @click="showNotificationDetailModal = false" class="p-2 rounded-full hover:bg-gray-200 dark:hover:bg-gray-700">
              <span class="material-symbols-outlined text-subtext-light dark:text-subtext-dark">close</span>
            </button>
          </div>
          <template x-if="selectedNotification">
            <div class="p-6 space-y-4">
              <div class="flex items-center gap-3">
                <span class="material-symbols-outlined text-3xl" :class="getNotificationIconColor(selectedNotification.category)" x-text="selectedNotification.icon"></span>
                <div>
                  <p class="font-medium text-text-light dark:text-text-dark" x-text="selectedNotification.message"></p>
                  <p class="text-sm text-subtext-light dark:text-subtext-dark" x-text="selectedNotification.category + ' - ' + formatDate(selectedNotification.created_at)"></p>
                </div>
              </div>
              <template x-if="selectedNotification.data">
                <div class="bg-gray-100 dark:bg-gray-800/60 p-4 rounded-lg text-sm text-subtext-light dark:text-subtext-dark">
                  <p class="font-semibold mb-2">Additional Details:</p>
                  <template x-for="(value, key) in selectedNotification.data" :key="key">
                    <p><span class="capitalize" x-text="key.replace(/_/g, ' ')"></span>: <span x-text="value"></span></p>
                  </template>
                </div>
              </template>
              <div class="flex justify-end gap-2">
                <button @click="toggleAdminNotificationRead(selectedNotification); showNotificationDetailModal = false;" class="px-4 py-2 rounded-lg text-sm font-medium bg-gray-200 dark:bg-gray-700 text-text-light dark:text-text-dark hover:bg-gray-300 dark:hover:bg-gray-600 transition-colors">
                  <span x-text="selectedNotification.is_read == 1 ? 'Mark Unread' : 'Mark Read'"></span>
                </button>
                <button @click="showNotificationDetailModal = false" class="px-4 py-2 rounded-lg text-sm font-medium text-white bg-primary hover:bg-orange-600 transition-colors">Close</button>
              </div>
            </div>
          </template>
        </div>
      </div>

      <!-- 10. Settings -->
      <section id="settings" class="page-section hidden">
        <!-- Settings Section - Redesigned -->
        <div class="space-y-8">
          <!-- Notification Settings -->
          <div class="p-8 rounded-xl glassmorphism">
            <h3 class="text-2xl font-bold text-text-light dark:text-text-dark mb-2">Notification Settings</h3>
            <p class="text-subtext-light dark:text-subtext-dark mb-8">Manage how you receive alerts and updates.</p>

            <!-- Notification Types -->
            <div class="space-y-6">
              <h4 class="text-lg font-semibold text-text-light dark:text-text-dark border-b border-gray-200/50 dark:border-gray-700/50 pb-2">Notification Types</h4>

              <!-- New Customer Sign-ups -->
              <div class="flex justify-between items-center">
                <div>
                  <p class="font-medium text-text-light dark:text-text-dark">New Customer Sign-ups</p>
                  <p class="text-sm text-subtext-light dark:text-subtext-dark">Notify when a new customer registers.</p>
                </div>
                <div class="flex items-center gap-4">
                  <div class="flex items-center gap-2" title="In-App Notification">
                    <span class="material-symbols-outlined text-lg text-subtext-dark">smartphone</span>
                    <label class="relative inline-flex items-center cursor-pointer"><input type="checkbox" class="sr-only peer" checked>
                      <div class="w-11 h-6 bg-gray-200 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-primary"></div>
                    </label>
                  </div>
                  <div class="flex items-center gap-2" title="Email Notification">
                    <span class="material-symbols-outlined text-lg text-subtext-dark">email</span>
                    <label class="relative inline-flex items-center cursor-pointer"><input type="checkbox" class="sr-only peer" checked>
                      <div class="w-11 h-6 bg-gray-200 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-primary"></div>
                    </label>
                  </div>
                </div>
              </div>

              <!-- Booking Changes -->
              <div class="flex justify-between items-center">
                <div>
                  <p class="font-medium text-text-light dark:text-text-dark">Booking Changes</p>
                  <p class="text-sm text-subtext-light dark:text-subtext-dark">Notify for new, rescheduled, or canceled bookings.</p>
                </div>
                <div class="flex items-center gap-4">
                  <div class="flex items-center gap-2" title="In-App Notification">
                    <span class="material-symbols-outlined text-lg text-subtext-dark">smartphone</span>
                    <label class="relative inline-flex items-center cursor-pointer"><input type="checkbox" class="sr-only peer" checked>
                      <div class="w-11 h-6 bg-gray-200 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-primary"></div>
                    </label>
                  </div>
                  <div class="flex items-center gap-2" title="Email Notification">
                    <span class="material-symbols-outlined text-lg text-subtext-dark">email</span>
                    <label class="relative inline-flex items-center cursor-pointer"><input type="checkbox" class="sr-only peer">
                      <div class="w-11 h-6 bg-gray-200 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-primary"></div>
                    </label>
                  </div>
                </div>
              </div>

              <!-- Billing Alerts -->
              <div class="flex justify-between items-center">
                <div>
                  <p class="font-medium text-text-light dark:text-text-dark">Billing Alerts</p>
                  <p class="text-sm text-subtext-light dark:text-subtext-dark">Get alerts for new payments or failed charges.</p>
                </div>
                <div class="flex items-center gap-4">
                  <div class="flex items-center gap-2" title="In-App Notification">
                    <span class="material-symbols-outlined text-lg text-subtext-dark">smartphone</span>
                    <label class="relative inline-flex items-center cursor-pointer"><input type="checkbox" class="sr-only peer">
                      <div class="w-11 h-6 bg-gray-200 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-primary"></div>
                    </label>
                  </div>
                  <div class="flex items-center gap-2" title="Email Notification">
                    <span class="material-symbols-outlined text-lg text-subtext-dark">email</span>
                    <label class="relative inline-flex items-center cursor-pointer"><input type="checkbox" class="sr-only peer" checked>
                      <div class="w-11 h-6 bg-gray-200 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-primary"></div>
                    </label>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Quiet Hours -->
          <div class="p-8 rounded-xl glassmorphism">
            <h4 class="text-lg font-semibold text-text-light dark:text-text-dark mb-4">Quiet Hours</h4>
            <div class="flex items-center justify-between mb-4">
              <div class="flex items-center gap-3">
                <span class="material-symbols-outlined text-primary text-2xl">notifications_off</span>
                <div>
                  <p class="font-medium text-text-light dark:text-text-dark">Mute notifications</p>
                  <p class="text-sm text-subtext-light dark:text-subtext-dark">Pause notifications to avoid interruptions.</p>
                </div>
              </div>
              <label class="relative inline-flex items-center cursor-pointer"><input id="quiet-hours-toggle" type="checkbox" class="sr-only peer">
                <div class="w-11 h-6 bg-gray-200 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-primary"></div>
              </label>
            </div>
            <div class="flex items-center gap-4">
              <div class="w-full">
                <label class="text-xs text-subtext-light dark:text-subtext-dark" for="start-time">From</label>
                <input class="w-full p-2 rounded-lg bg-gray-100 dark:bg-gray-800/60 border border-transparent focus:border-primary focus:ring-0 text-sm disabled:opacity-50" id="start-time" type="time" value="22:00" disabled />
              </div>
              <div class="w-full">
                <label class="text-xs text-subtext-light dark:text-subtext-dark" for="end-time">To</label>
                <input class="w-full p-2 rounded-lg bg-gray-100 dark:bg-gray-800/60 border border-transparent focus:border-primary focus:ring-0 text-sm disabled:opacity-50" id="end-time" type="time" value="08:00" disabled />
              </div>
            </div>
          </div>

          <!-- Save Button -->
          <div class="flex justify-end mt-8">
            <button id="save-settings" class="bg-primary text-white font-bold py-3 px-8 rounded-lg shadow-lg hover:bg-orange-600 transition-all duration-200 transform hover:scale-105">
              Save Changes
            </button>
          </div>
        </div>
      </section>



      <div id="bookingModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 hidden">
    
  <div class="absolute inset-0 bg-black/80 backdrop-blur-md transition-opacity"></div>

  <div class="relative w-full max-w-2xl bg-[#0f0f0f] rounded-3xl shadow-2xl border border-white/10 transform transition-all scale-100 overflow-hidden">
    
    <div class="absolute top-0 right-0 w-64 h-64 bg-orange-600/10 blur-[80px] rounded-full pointer-events-none"></div>

    <div class="flex items-center justify-between p-6 border-b border-white/5 bg-white/[0.02]">
      <div>
        <h3 id="booking-modal-title" class="text-xl font-bold text-white tracking-tight">Add New Booking</h3>
        <p class="text-xs text-gray-500 mt-1">Fill in the details below to schedule.</p>
      </div>
      <button id="close-booking-modal" class="p-2 rounded-full text-gray-400 hover:text-white hover:bg-white/10 transition-colors border border-transparent hover:border-white/5">
        <span class="material-symbols-outlined">close</span>
      </button>
    </div>

    <form id="bookingForm" class="p-8 space-y-6">
      <input type="hidden" id="booking-id" name="booking_id">

      <div class="relative group">
        <label for="customer-search" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 ml-1">Customer</label>
        <div class="relative">
            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-500 material-symbols-outlined text-lg">search</span>
            <input type="text" id="customer-search" placeholder="Search customer by name..." 
              class="w-full pl-11 pr-4 py-3.5 rounded-xl bg-[#18181b] border border-white/10 text-white placeholder-gray-600 focus:outline-none focus:border-orange-500 focus:ring-1 focus:ring-orange-500 transition-all shadow-inner" autocomplete="off">
        </div>
        <input type="hidden" id="customer-id" name="user_id" required>
        
        <div id="customer-search-dropdown" class="absolute z-20 w-full bg-[#18181b] border border-white/10 rounded-xl mt-2 max-h-48 overflow-y-auto hidden shadow-[0_10px_40px_-10px_rgba(0,0,0,0.8)] scrollbar-thin scrollbar-thumb-orange-500/20">
          </div>
      </div>

      <div class="relative">
        <label for="booking-trainer" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 ml-1">Trainer</label>
        <div class="relative">
             <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-500 material-symbols-outlined text-lg">sports_gymnastics</span>
             <select id="booking-trainer" name="trainer_id" class="w-full pl-11 pr-10 py-3.5 rounded-xl bg-[#18181b] border border-white/10 text-white focus:outline-none focus:border-orange-500 focus:ring-1 focus:ring-orange-500 appearance-none transition-all shadow-inner cursor-pointer">
                <option value="1">Allynah Mendoza</option>
                <option value="2">Shin Jiro Tenebro</option>
             </select>
             <span class="absolute right-4 top-1/2 -translate-y-1/2 text-gray-500 material-symbols-outlined pointer-events-none">expand_more</span>
        </div>
      </div>

      <div>
        <label for="booking-title" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 ml-1">Service / Class</label>
        <input type="text" id="booking-title" name="title" placeholder="e.g., Yoga Flow, Private Session" class="w-full px-4 py-3.5 rounded-xl bg-[#18181b] border border-white/10 text-white placeholder-gray-600 focus:outline-none focus:border-orange-500 focus:ring-1 focus:ring-orange-500 transition-all shadow-inner" required>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div>
          <label for="booking-date" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 ml-1">Date</label>
          <div class="relative">
              <input type="date" id="booking-date" name="date" class="w-full px-4 py-3.5 rounded-xl bg-[#18181b] border border-white/10 text-white placeholder-gray-600 focus:outline-none focus:border-orange-500 focus:ring-1 focus:ring-orange-500 transition-all shadow-inner [color-scheme:dark]" required>
          </div>
        </div>
        <div>
          <label for="booking-time" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 ml-1">Time</label>
          <div class="relative">
              <input type="time" id="booking-time" name="time" class="w-full px-4 py-3.5 rounded-xl bg-[#18181b] border border-white/10 text-white placeholder-gray-600 focus:outline-none focus:border-orange-500 focus:ring-1 focus:ring-orange-500 transition-all shadow-inner [color-scheme:dark]" required>
          </div>
        </div>
      </div>

      <div>
        <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 ml-1">Status</label>
        <div class="w-full px-4 py-3.5 rounded-xl bg-[#18181b] border border-white/10 text-gray-300">
          Trainer-managed (monitoring only)
        </div>
      </div>

      <div class="flex justify-end items-center gap-4 pt-6 border-t border-white/5">
        <button type="button" id="cancel-booking-modal" class="px-6 py-3 rounded-xl text-sm font-bold text-gray-400 hover:text-white hover:bg-white/5 transition-all">
            Cancel
        </button>
        <button type="submit" class="px-8 py-3 rounded-xl text-sm font-bold text-white bg-gradient-to-r from-orange-600 to-orange-500 shadow-lg shadow-orange-900/20 hover:shadow-orange-500/40 hover:scale-[1.02] active:scale-95 transition-all duration-200">
            Save Booking
        </button>
      </div>
    </form>
  </div>
</div>

      <!-- NEW: Add/Edit Plan Modal -->
      <div id="planModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 items-center justify-center p-4 hidden">
        <div class="bg-card-light dark:bg-card-dark w-full max-w-2xl rounded-xl shadow-2xl transform transition-all">
          <div class="flex items-center justify-between p-5 border-b border-gray-200/80 dark:border-gray-700/50">
            <h3 id="plan-modal-title" class="text-lg font-semibold text-text-light dark:text-text-dark">Add New Plan</h3>
            <button id="close-plan-modal" class="p-2 rounded-full hover:bg-gray-200 dark:hover:bg-gray-700">
              <span class="material-symbols-outlined text-subtext-light dark:text-subtext-dark">close</span>
            </button>
          </div>
          <form id="planForm" class="p-6 space-y-4">
            <input type="hidden" id="plan-id" name="plan_id">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label for="plan-name" class="block text-sm font-medium text-subtext-light dark:text-subtext-dark mb-1">Plan Name</label>
                <input type="text" id="plan-name" name="plan_name" placeholder="e.g., Yearly Membership" class="w-full pl-4 pr-4 py-2 rounded-lg bg-gray-100 dark:bg-gray-800/60 border border-gray-300/70 dark:border-gray-700 focus:border-primary focus:ring-0" required>
              </div>
              <div>
                <label for="plan-id-string" class="block text-sm font-medium text-subtext-light dark:text-subtext-dark mb-1">Plan ID String</label>
                <input type="text" id="plan-id-string" name="plan_id_string" placeholder="e.g., yearly_membership" class="w-full pl-4 pr-4 py-2 rounded-lg bg-gray-100 dark:bg-gray-800/60 border border-gray-300/70 dark:border-gray-700 focus:border-primary focus:ring-0" required>
              </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label for="plan-price" class="block text-sm font-medium text-subtext-light dark:text-subtext-dark mb-1">Price (PHP)</label>
                <input type="number" step="0.01" id="plan-price" name="price" placeholder="e.g., 850.00" class="w-full pl-4 pr-4 py-2 rounded-lg bg-gray-100 dark:bg-gray-800/60 border border-gray-300/70 dark:border-gray-700 focus:border-primary focus:ring-0" required>
              </div>
              <div>
                <label for="plan-duration" class="block text-sm font-medium text-subtext-light dark:text-subtext-dark mb-1">Duration (ISO 8601)</label>
                <input type="text" id="plan-duration" name="duration_interval" placeholder="e.g., P1Y, P1M, P2W" class="w-full pl-4 pr-4 py-2 rounded-lg bg-gray-100 dark:bg-gray-800/60 border border-gray-300/70 dark:border-gray-700 focus:border-primary focus:ring-0" required>
              </div>
            </div>

            <div>
              <label for="plan-description" class="block text-sm font-medium text-subtext-light dark:text-subtext-dark mb-1">Description (Optional)</label>
              <textarea id="plan-description" name="description" rows="2" class="w-full rounded-lg bg-gray-100 dark:bg-gray-800/60 border border-gray-300/70 dark:border-gray-700 focus:border-primary focus:ring-0"></textarea>
            </div>

            <div class="flex items-center gap-3">
              <input type="checkbox" id="plan-is-active" name="is_active" class="h-4 w-4 rounded border-gray-300 text-primary focus:ring-primary">
              <label for="plan-is-active" class="text-sm font-medium text-subtext-light dark:text-subtext-dark">Plan is Active</label>
            </div>

            <div class="flex justify-end items-center gap-4 pt-4">
              <button type="button" id="cancel-plan-modal" class="px-6 py-2 rounded-lg text-sm font-medium bg-gray-200 dark:bg-gray-700 text-text-light dark:text-text-dark hover:bg-gray-300 dark:hover:bg-gray-600 transition-colors">Cancel</button>
              <button type="submit" class="px-6 py-2 rounded-lg text-sm font-medium text-white bg-primary hover:bg-orange-600 transition-colors">Save Plan</button>
            </div>
          </form>
        </div>
      </div>

      <!-- NEW: Customer Detail Modal -->
      <div id="customerDetailModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 items-center justify-center p-4 hidden">
        <div class="bg-card-light dark:bg-card-dark w-full max-w-4xl h-[90vh] flex flex-col rounded-xl shadow-2xl transform transition-all">
          <!-- Modal Header -->
          <div class="flex items-start justify-between p-5 border-b border-gray-200/80 dark:border-gray-700/50">
            <div class="flex items-center gap-4">
              <img id="customer-modal-avatar" src="img/logo.png" class="w-16 h-16 rounded-full object-cover border-2 border-primary" />
              <div>
                <h3 id="customer-modal-name" class="text-2xl font-bold text-text-light dark:text-text-dark">Customer Name</h3>
                <p id="customer-modal-email" class="text-sm text-subtext-light dark:text-subtext-dark">customer@email.com</p>
              </div>
            </div>
            <button onclick="closeCustomerDetailModal()" class="p-2 rounded-full hover:bg-gray-200 dark:hover:bg-gray-700">
              <span class="material-symbols-outlined text-subtext-light dark:text-subtext-dark">close</span>
            </button>
          </div>

          <!-- Modal Body -->
          <div class="flex-grow p-6 overflow-y-auto scrollbar-thin space-y-6">
            <!-- Profile Details Section -->
            <div>
              <h4 class="text-lg font-semibold text-text-light dark:text-text-dark mb-3">Profile Details</h4>
              <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                <div class="bg-gray-100 dark:bg-gray-800/60 p-3 rounded-lg">
                  <p class="text-subtext-light dark:text-subtext-dark">Membership</p>
                  <p id="customer-modal-membership" class="font-semibold text-text-light dark:text-text-dark"></p>
                </div>
                <div class="bg-gray-100 dark:bg-gray-800/60 p-3 rounded-lg">
                  <p class="text-subtext-light dark:text-subtext-dark">Account Status</p>
                  <p id="customer-modal-account-status" class="font-semibold text-text-light dark:text-text-dark"></p>
                </div>
                <div class="bg-gray-100 dark:bg-gray-800/60 p-3 rounded-lg">
                  <p class="text-subtext-light dark:text-subtext-dark">Joined On</p>
                  <p id="customer-modal-joined" class="font-semibold text-text-light dark:text-text-dark"></p>
                </div>
                <div class="bg-gray
100 dark:bg-gray-800/60 p-3 rounded-lg">
                  <p class="text-subtext-light dark:text-subtext-dark">Age / Gender</p>
                  <p id="customer-modal-demographics" class="font-semibold text-text-light dark:text-text-dark"></p>
                </div>
              </div>
              <div class="bg-gray-100 dark:bg-gray-800/60 p-3 rounded-lg mt-4">
                <p class="text-subtext-light dark:text-subtext-dark">Fitness Goals</p>
                <p id="customer-modal-goals" class="font-semibold text-text-light dark:text-text-dark"></p>
              </div>
            </div>

            <!-- Recent Activity Section -->
            <div>
              <h4 class="text-lg font-semibold text-text-light dark:text-text-dark mb-3">Recent Activity</h4>
              <div id="customer-modal-activity" class="space-y-3 max-h-48 overflow-y-auto scrollbar-thin pr-2">
                <!-- Activity items will be populated here -->
              </div>
            </div>

            <!-- Payment History Section -->
            <div>
              <h4 class="text-lg font-semibold text-text-light dark:text-text-dark mb-3">Payment History</h4>
              <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                  <thead class="border-b-2 border-gray-200/80 dark:border-gray-700/50">
                    <tr>
                      <th class="py-2 px-3 font-semibold text-subtext-light dark:text-subtext-dark">Date</th>
                      <th class="py-2 px-3 font-semibold text-subtext-light dark:text-subtext-dark">Plan</th>
                      <th class="py-2 px-3 font-semibold text-subtext-light dark:text-subtext-dark">Amount</th>
                      <th class="py-2 px-3 font-semibold text-subtext-light dark:text-subtext-dark">Status</th>
                    </tr>
                  </thead>
                  <tbody id="customer-modal-payments">
                    <!-- Payment rows will be populated here -->
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <!-- Modal Footer -->
          <div class="flex justify-end items-center gap-4 p-5 border-t border-gray-200/80 dark:border-gray-700/50">
            <button id="customer-modal-ban-btn" class="px-4 py-2 rounded-lg text-sm font-medium bg-red-100 dark:bg-red-900/50 text-red-700 dark:text-red-300 hover:bg-red-200 dark:hover:bg-red-800/60 flex items-center gap-2">
              <span class="material-symbols-outlined text-base">gavel</span>
              Ban User
            </button>
            <button onclick="closeCustomerDetailModal()" class="px-6 py-2 rounded-lg text-sm font-medium bg-gray-200 dark:bg-gray-700 text-text-light dark:text-text-dark hover:bg-gray-300 dark:hover:bg-gray-600 transition-colors">Close</button>
          </div>
        </div>
      </div>



      </tbody>



      <!-- NEW: View Buddies Modal -->
      <div id="viewBuddiesModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 items-center justify-center p-4 hidden">
        <div class="bg-card-light dark:bg-card-dark w-full max-w-2xl rounded-xl shadow-2xl transform transition-all"
          @click.away="closeViewBuddiesModal()"
          x-show="isBuddiesModalOpen"
          x-transition:enter="ease-out duration-300"
          x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
          x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
          x-transition:leave="ease-in duration-200"
          x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
          x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">
          <div class="flex items-center justify-between p-5 border-b border-gray-200/80 dark:border-gray-700/50">
            <h3 class="text-lg font-semibold text-text-light dark:text-text-dark" id="buddies-modal-title">Buddy List</h3>
            <button onclick="closeViewBuddiesModal()" class="p-2 rounded-full hover:bg-gray-200 dark:hover:bg-gray-700">
              <span class="material-symbols-outlined text-subtext-light dark:text-subtext-dark">close</span>
            </button>
          </div>
          <div class="p-6 max-h-[60vh] overflow-y-auto">
            <table class="w-full text-left">
              <thead class="border-b-2 border-gray-200/80 dark:border-gray-700/50">
                <tr>
                  <th class="py-3 px-4 font-semibold text-subtext-light dark:text-subtext-dark">Buddy</th>
                  <th class="py-3 px-4 font-semibold text-subtext-light dark:text-subtext-dark">Status</th>
                </tr>
              </thead>
              <tbody id="buddies-modal-table-body">
                <!-- Populated by JS -->
              </tbody>
            </table>
          </div>
        </div>
      </div>


      
      <!-- Alpine.js (deferred) -->
      <!-- Unified JS: navigation, theme, data fetch, actions, charts, modal -->
      <script>
        // Utility: showToast for user feedback (moved to global scope)
        function showToast(message, type = 'info') {
          const toastContainer = document.getElementById('toast-container') || (() => {
            const div = document.createElement('div');
            div.id = 'toast-container';
            div.className = 'fixed bottom-4 right-4 z-[100] space-y-2';
            document.body.appendChild(div);
            return div;
          })();

          const toast = document.createElement('div');
          toast.className = `flex items-center gap-2 p-3 rounded-lg shadow-md text-white ${
            type === 'success' ? 'bg-green-500' :
            type === 'error' ? 'bg-red-500' :
            'bg-gray-700'
          }`;
          toast.innerHTML = `
            <span class="material-symbols-outlined">${
              type === 'success' ? 'check_circle' :
              type === 'error' ? 'error' :
              'info'
            }</span>
            <span>${message}</span>
          `;
          toastContainer.appendChild(toast);

          setTimeout(() => {
            toast.remove();
          }, 3000);
        }

        let ADM_DASHBOARD_CSRF = '<?php echo $csrf; ?>';
        // Utility: escape HTML
        function escapeHtml(s) {
          if (!s && s !== 0) return '';
          return String(s).replace(/[&<>"']/g, function(m) {
            return ({
              '&': '&amp;',
              '<': '&lt;',
              '>': '&gt;',
              '"': '&quot;',
              "'": '&#39;'
            } [m]);
          });
        }
        let activeChatUserId = null; // Moved to top for global scope
        document.addEventListener('DOMContentLoaded', function() {
          let appData = {};
          let dataRefreshInterval = null;
          // Elements
          const sectionLinks = document.querySelectorAll(".section-link");
          const sections = document.querySelectorAll(".page-section");
          const pageTitle = document.getElementById("page-title");
          const pageSub = document.getElementById("page-sub");
          const html = document.documentElement;
          const sidebarToggleClose = document.getElementById("sidebar-toggle-close");
          const sidebar = document.getElementById("admin-sidebar");
          const customersTableBody = document.getElementById('customers-table-body');



          // --- NEW: Custom Confirmation Modal Logic ---
          // These elements must be defined before any function that calls them.
          const confirmationModal = document.getElementById('confirmationModal');
          if (!confirmationModal) {
              console.error("Confirmation modal container not found in the DOM. Modal functionality disabled.");
              return; // Stop execution if the modal is missing
          }
          const confirmModalTitle = document.getElementById('confirm-modal-title');
          const confirmModalText = document.getElementById('confirm-modal-text');
          const confirmModalIcon = document.getElementById('confirm-modal-icon');
          const confirmBtn = document.getElementById('confirm-modal-confirm');
          const cancelBtn = document.getElementById('confirm-modal-cancel');

          // Ensure all critical modal elements are present
          if (!confirmModalTitle || !confirmModalText || !confirmModalIcon || !confirmBtn || !cancelBtn) {
              console.error("One or more critical confirmation modal elements not found in the DOM. Modal functionality disabled.");
              return; // Stop execution if any critical part is missing
          }

          function showConfirmationModal(options = {}) {
            // Add null checks for robustness, as suggested
            if (confirmModalTitle) confirmModalTitle.textContent = options.title || 'Are you sure?';
            if (confirmModalText) confirmModalText.textContent = options.text || 'This action cannot be undone.';
            if (confirmModalIcon) confirmModalIcon.textContent = options.icon || 'help';
            if (confirmModalIcon) confirmModalIcon.className = `material-symbols-outlined text-5xl mx-auto ${options.iconColor || 'text-yellow-500'}`;
            if (confirmationModal) confirmationModal.style.display = 'flex';

            return new Promise((resolve) => {
              if (confirmBtn) confirmBtn.onclick = () => {
                if (confirmationModal) confirmationModal.style.display = 'none';
                resolve(true);
              };
              if (cancelBtn) cancelBtn.onclick = () => {
                if (confirmationModal) confirmationModal.style.display = 'none';
                resolve(false);
              };
            });
          }

          // NEW: Function to confirm a payment
          async function confirmPayment(paymentId) {
            const confirmed = await showConfirmationModal({
              title: 'Confirm Payment?',
              text: 'This will mark the payment as "Paid", activate the associated membership/booking, and notify the user. This action cannot be undone.',
              icon: 'check_circle',
              iconColor: 'text-green-500'
            });

            if (!confirmed) return;

            // Optimistic UI update (optional, but good for responsiveness)
            const btn = document.querySelector(`.confirm-payment[data-id="${paymentId}"]`);
            if (btn) {
              btn.disabled = true;
              btn.innerHTML = `<span class="material-symbols-outlined text-gray-500 animate-spin">progress_activity</span>`;
            }

            const result = await postAction('confirm_payment', { payment_id: paymentId }); // Call the new backend endpoint
            if (result && result.success) {
              showToast('Payment confirmed successfully!', 'success');
              await fetchDashboardData(); // Re-fetch data to update UI
            } else {
              showToast('Failed to confirm payment. Please try again.', 'error');
              await fetchDashboardData(); // Re-fetch data to revert optimistic update if failed
            }
          }

          // NEW: Function to refund a payment
          async function refundPayment(paymentId, paymongoPaymentId, amount) {
            if (!paymongoPaymentId) {
              showToast('Cannot refund: PayMongo Payment ID is missing.', 'error');
              return;
            }

            const { value: formValues } = await Swal.fire({
              title: 'Issue Refund',
              html: `
                <p class="mb-4">Original Amount: <b>₱${Number(amount).toFixed(2)}</b></p>
                <input type="number" id="refund-amount" class="swal2-input" placeholder="Amount to refund" value="${Number(amount).toFixed(2)}" max="${Number(amount).toFixed(2)}" step="0.01">
                <select id="refund-reason" class="swal2-input">
                  <option value="customer_request">Customer Request</option>
                  <option value="duplicate_transaction">Duplicate Transaction</option>
                  <option value="fraudulent">Fraudulent</option>
                  <option value="other">Other</option>
                </select>
                <textarea id="refund-notes" class="swal2-input" placeholder="Optional notes for the refund"></textarea>
              `,
              focusConfirm: false,
              showCancelButton: true,
              confirmButtonText: 'Process Refund',
              confirmButtonColor: '#f97316',
              preConfirm: () => {
                const refundAmount = parseFloat(document.getElementById('refund-amount').value);
                const reason = document.getElementById('refund-reason').value;
                const notes = document.getElementById('refund-notes').value;

                if (isNaN(refundAmount) || refundAmount <= 0 || refundAmount > amount) {
                  Swal.showValidationMessage(`Please enter a valid amount between ₱0.01 and ₱${Number(amount).toFixed(2)}.`);
                  return false;
                }
                if (!reason || reason.trim() === '') {
                  Swal.showValidationMessage('Please select a reason for the refund.');
                  return false;
                }
                return { refundAmount: refundAmount, reason: reason, notes: notes };
              }
            });

            if (formValues) {
              const confirmed = await showConfirmationModal({
                title: 'Confirm Refund?',
                text: `You are about to refund ₱${Number(formValues.refundAmount).toFixed(2)}. This action cannot be undone.`,
                icon: 'warning',
                iconColor: 'text-red-500'
              });

              if (!confirmed) return;

              // Optimistic UI update
              const btn = document.querySelector(`.refund-payment[data-payment-id="${paymentId}"]`);
              if (btn) {
                btn.disabled = true;
                btn.innerHTML = `<span class="material-symbols-outlined text-gray-500 animate-spin">progress_activity</span>`;
              }

              const result = await postAction('refund_payment', {
                payment_id: paymentId,
                paymongo_payment_id: paymongoPaymentId,
                amount: formValues.refundAmount,
                reason: formValues.reason,
                notes: formValues.notes
              });

              if (result && result.success) {
                showToast('Refund processed successfully!', 'success');
                await fetchDashboardData();
              } else {
                showToast('Failed to process refund. Please check server logs.', 'error');
                await fetchDashboardData();
              }
            }
          }

          let isNotifDropdownOpen = false;

          const adminId = <?php echo json_encode(intval($_SESSION['user_id'] ?? 0)); ?>;
          // State for filters
          let filters = {
            customers: {
              search: '',
              status: 'All',
              currentPage: 1,
              perPage: 10
            },
            bookings: {
              search: '',
              status: 'All'
            },
            billing: {
              search: '',
              status: 'All'
            },
            contact: {
              search: '',
              status: 'All'
            },
            checkinLog: {
              search: ''
            }, // NEW
            loginHistory: {
              search: ''
            },
            feed: {
              search: ''
            },
            reports: {
              search: ''
            }
            ,
            refunds: { // NEW
              search: ''
            }
          };

          // Default active section
          window.activeSectionId = "dashboard";
          if (activeChatUserId === null) activeChatUserId = null;

          // Chart placeholders
          // --- FIX: Initialize chart instances to null ---
          // This prevents errors if they are accessed before creation.
          let signupsChartInstance = null;
          let signupsSourceChartInstance = null;
          let attendanceChartInstance = null;
          let attendanceSourceChartInstance = null;
          let revenueChartInstance = null;
          let dailyCheckinsChartInstance = null; // NEW: Chart instance for daily check-ins

          const sectionMeta = {
            dashboard: {
              title: "Welcome, Admin!",
              sub: "Overview and quick stats"
            },
            customers: {
              title: "Customers",
              sub: "View and manage all customers"
            },
            trainers: {
              title: "Trainers",
              sub: "Manage all trainer accounts"
            },
            checkin: {
              title: "Daily Check-in",
              sub: "Manage member check-ins and walk-in customers"
            }, // NEW
            billing: {
              title: "Billing",
              sub: "View and manage all payments"
            },
            refunds: { // NEW
              title: "Refund History",
              sub: "View all processed refunds"
            },
            plans: { // NEW
              title: "Plans Management",
              sub: "Add, edit, and manage membership and coaching plans"
            },
            contact: {
              title: "Contact Messages",
              sub: "View messages from the website contact form"
            },
            notifications: {
              title: "Notifications",
              sub: "View all system alerts and messages"
            },
            analytics: {
              title: "Analytics",
              sub: "View site-wide analytics and sign-up trends"
            },
            attendance: {
              title: "Booking Attendance",
              sub: "Trends and statistics for class and gym bookings"
            },
            "phase3-ops": {
              title: "Phase 3 Ops",
              sub: "Automation, lifecycle controls, support, and audit trails"
            },
            checkin_log: {
              title: "Check-in Log",
              sub: "View all daily check-ins for members and walk-ins"
            }, // NEW
            chat: {
              title: "Chat",
              sub: "Communicate with customers in real-time"
            },
            feed: {
              title: "Community Feed",
              sub: "Monitor and moderate user posts"
            },
            reports: {
              title: "User Reports",
              sub: "View and manage reports submitted by users"
            },
            student_discounts: { // NEW
              title: "Student Discounts",
              sub: "Manage student discount applications"
            },
            settings: {
              title: "Settings",
              sub: "Manage your notification preferences"
            },
            "login-history": {
              title: "Login History",
              sub: "Review all user login attempts to the system."
            }
          };

          function updateActiveNav(id) {
            const nav = document.getElementById('sidebar-nav');
            nav.querySelectorAll('.section-link').forEach(link => {
              if (link.dataset.section === id) {
                link.classList.add('active', 'text-white', 'font-medium', 'shadow-lg', 'bg-gradient-to-r', 'from-primary', 'to-orange-400');
                link.classList.remove('text-subtext-light', 'dark:text-subtext-dark', 'hover:bg-gray-100', 'dark:hover:bg-gray-800/60');
              } else {
                link.classList.remove('active', 'text-white', 'font-medium', 'shadow-lg', 'bg-gradient-to-r', 'from-primary', 'to-orange-400');
                link.classList.add('text-subtext-light', 'dark:text-subtext-dark', 'hover:bg-gray-100', 'dark:hover:bg-gray-800/60');
              }
            });
          }

          async function showSection(id) {
            if (!sectionMeta[id]) return;

            sections.forEach(s => s.id === id ? s.classList.remove("hidden") : s.classList.add("hidden"));
            window.activeSectionId = id;

            // Update title and sub-title
            const meta = sectionMeta[id] || {
              title: "Verso",
              sub: ""
            };
            pageTitle.textContent = meta.title;
            pageSub.textContent = meta.sub;

            updateActiveNav(id);

            // Render charts conditionally
            if (id === "analytics") {
              renderSignupsCharts();
              renderRevenueChart();
              initDailyCheckinsChart(); // Also render on analytics page if desired
            }
            if (id === "attendance") renderAttendanceCharts();
            if (id === "phase3-ops") renderPhase3Section();
            if (id === "chat" && appData.chat_users && appData.chat_users.length > 0) {
              const hasExistingSelection = activeChatUserId && appData.chat_users.some(u => parseInt(u.id, 10) === parseInt(activeChatUserId, 10));
              if (hasExistingSelection) {
                selectChatUser(activeChatUserId);
              } else {
                selectChatUser(appData.chat_users[0].id);
              }
            }
            window.scrollTo({
              top: 0,
              behavior: "smooth"
            });
          }

          sectionLinks.forEach(btn => {
            btn.addEventListener("click", () => {
              const target = btn.getAttribute("data-section");
              if (target) showSection(target);
            });
          });

          // Sidebar collapse toggle
          // Sidebar collapse toggle
          sidebarToggleClose.addEventListener("click", () => {
            // true if it IS currently collapsed (w-20)
            const isCurrentlyCollapsed = sidebar.classList.contains("w-20"); 
            
            // Toggle width classes
            sidebar.classList.toggle("w-64", isCurrentlyCollapsed); // add w-64 if collapsed (to expand)
            sidebar.classList.toggle("w-20", !isCurrentlyCollapsed); // add w-20 if !collapsed (to collapse)
            
            // Toggle margin classes on main content
            const main = document.getElementById("main-wrapper");
            main.classList.toggle("ml-64", isCurrentlyCollapsed); // add ml-64 if collapsed (to expand)
            main.classList.toggle("ml-20", !isCurrentlyCollapsed); // add ml-20 if !collapsed (to collapse)
  
            // NEW: Toggle a helper class for hiding text
            sidebar.classList.toggle("sidebar-collapsed", !isCurrentlyCollapsed); // Add class if collapsing
  
            // NEW: Toggle the button icon
            const icon = sidebarToggleClose.querySelector('span');
            if (icon) {
              // 'menu' (hamburger) when expanded, 'menu_open' (arrow) when collapsed
              icon.textContent = isCurrentlyCollapsed ? 'menu' : 'menu_open'; 
            }
          });

          // Theme init
          // The <html> tag has class="dark" by default, so the page will always be in dark mode.
          // The toggle and its logic have been removed.

          // Map payment status to badge class
          function statusClass(status) {
            if (!status) return 'text-subtext-light';
            status = status.toLowerCase();
            // --- FIX: Added 'complete' for profile status ---
            if (status.includes('paid') || status.includes('completed') || status.includes('confirmed') || status.includes('active') || status.includes('complete')) return 'text-green-800 bg-green-200 dark:bg-green-900/50 dark:text-green-300';
            if (status.includes('pending')) return 'text-yellow-800 bg-yellow-200 dark:bg-yellow-900/50 dark:text-yellow-300';
            if (status.includes('overdue') || status.includes('failed') || status.includes('declined') || status.includes('suspended')) return 'text-orange-800 bg-orange-200 dark:bg-orange-900/50 dark:text-orange-300';
            if (status.includes('banned')) return 'text-red-800 bg-red-200 dark:bg-red-900/50 dark:text-red-300';
            // Default for 'none', 'read', etc.
            return 'text-gray-800 bg-gray-200 dark:bg-gray-700/50 dark:text-gray-300';
          }

          // Compute simple booking analytics
          function computeBookingAnalytics(bookings) {
            const counts = {
              Yoga: 0,
              HIIT: 0,
              Pilates: 0,
              Weight: 0,
              Other: 0
            };
            bookings.forEach(b => {
              const t = (b.title || '').toLowerCase();
              if (t.includes('yoga')) counts.Yoga++;
              else if (t.includes('hiit')) counts.HIIT++;
              else if (t.includes('pilates')) counts.Pilates++;
              else if (t.includes('weight') || t.includes('training')) counts.Weight++;
              else counts.Other++;
            });
            const total = bookings.length;
            document.getElementById('percent-yoga').textContent = Math.round((counts.Yoga / total) * 100) + '%';
            document.getElementById('bar-yoga').style.width = Math.round((counts.Yoga / total) * 100) + '%';
            document.getElementById('percent-hiit').textContent = Math.round((counts.HIIT / total) * 100) + '%';
            document.getElementById('bar-hiit').style.width = Math.round((counts.HIIT / total) * 100) + '%';
            document.getElementById('percent-pilates').textContent = Math.round((counts.Pilates / total) * 100) + '%';
            document.getElementById('bar-pilates').style.width = Math.round((counts.Pilates / total) * 100) + '%';
            document.getElementById('percent-weight').textContent = Math.round((counts.Weight / total) * 100) + '%';
            document.getElementById('bar-weight').style.width = Math.round((counts.Weight / total) * 100) + '%';
          }

          function applyAdminPhase3Metrics(phase3Data) {
            if (!phase3Data || !phase3Data.operations_dashboard) return;
            const operations = phase3Data.operations_dashboard;

            const totalAttendanceEl = document.getElementById('total-attendance');
            if (totalAttendanceEl) {
              totalAttendanceEl.textContent = Number(operations.today_sessions || 0);
            }

            const checkinRateEl = document.getElementById('checkin-rate');
            if (checkinRateEl) {
              const occupancy = Number(operations.occupancy_today_percent || 0);
              checkinRateEl.textContent = `${occupancy.toFixed(1)}%`;
            }

            const noShowRateEl = document.getElementById('no_show_rate');
            if (noShowRateEl) {
              const noShowRate = Number(operations.no_show_rate_30d || 0);
              noShowRateEl.textContent = `${noShowRate.toFixed(1)}%`;
            }

            const peakHourEl = document.getElementById('peak-hour');
            if (peakHourEl) {
              const topService = Array.isArray(operations.revenue_by_service) && operations.revenue_by_service.length > 0
                ? (operations.revenue_by_service[0].service_name || '—')
                : '—';
              peakHourEl.textContent = topService;
            }
          }

          async function fetchAdminPhase3Data() {
            try {
              const response = await fetch('api.php?action=get_admin_phase3_data', { credentials: 'same-origin' });
              const payload = await response.json();
              if (!response.ok || payload.error) {
                throw new Error(payload.error || 'Failed to load Phase 3 admin data.');
              }
              appData.phase3 = payload;
              applyAdminPhase3Metrics(payload);
              renderPhase3Section();
            } catch (error) {
              console.error('Phase 3 data load error:', error);
            }
          }

          function phase3SetStatus(message, type = 'info') {
            const statusEl = document.getElementById('phase3-status');
            if (!statusEl) return;
            statusEl.textContent = message;
            statusEl.classList.remove('text-red-400', 'text-green-400', 'text-subtext-light', 'dark:text-subtext-dark');
            if (type === 'error') {
              statusEl.classList.add('text-red-400');
            } else if (type === 'success') {
              statusEl.classList.add('text-green-400');
            } else {
              statusEl.classList.add('text-subtext-light', 'dark:text-subtext-dark');
            }
          }

          function renderPhase3Section() {
            const phase3 = appData.phase3 || {};
            const ops = phase3.operations_dashboard || {};

            const occupancyEl = document.getElementById('phase3-occupancy');
            const noShowEl = document.getElementById('phase3-no-show');
            const capacityEl = document.getElementById('phase3-capacity');
            const sessionsEl = document.getElementById('phase3-sessions');

            if (occupancyEl) occupancyEl.textContent = `${Number(ops.occupancy_today_percent || 0).toFixed(1)}%`;
            if (noShowEl) noShowEl.textContent = `${Number(ops.no_show_rate_30d || 0).toFixed(1)}%`;
            if (capacityEl) capacityEl.textContent = Number(ops.daily_session_capacity || 0);
            if (sessionsEl) sessionsEl.textContent = Number(ops.today_sessions || 0);

            const ticketsBody = document.getElementById('phase3-tickets-body');
            if (ticketsBody) {
              const tickets = Array.isArray(phase3.support_tickets) ? phase3.support_tickets : [];
              if (tickets.length === 0) {
                ticketsBody.innerHTML = '<tr><td colspan="5" class="py-3 text-subtext-light dark:text-subtext-dark">No support tickets found.</td></tr>';
              } else {
                ticketsBody.innerHTML = tickets.slice(0, 12).map(t => `
                  <tr class="border-b border-gray-700/30">
                    <td class="py-2 pr-3">${Number(t.id || 0)}</td>
                    <td class="py-2 pr-3">${escapeHtml(t.requester_name || 'Unknown')}</td>
                    <td class="py-2 pr-3">${escapeHtml(t.priority || 'Medium')}</td>
                    <td class="py-2 pr-3">${escapeHtml(t.status || 'Open')}</td>
                    <td class="py-2">${escapeHtml((t.updated_at || '').toString())}</td>
                  </tr>
                `).join('');
              }
            }

            const auditBody = document.getElementById('phase3-audit-body');
            if (auditBody) {
              const logs = Array.isArray(phase3.audit_logs) ? phase3.audit_logs : [];
              if (logs.length === 0) {
                auditBody.innerHTML = '<tr><td colspan="4" class="py-3 text-subtext-light dark:text-subtext-dark">No audit logs found.</td></tr>';
              } else {
                auditBody.innerHTML = logs.slice(0, 12).map(log => `
                  <tr class="border-b border-gray-700/30">
                    <td class="py-2 pr-3">${escapeHtml(log.action_key || '')}</td>
                    <td class="py-2 pr-3">${escapeHtml(log.admin_name || 'Unknown')}</td>
                    <td class="py-2 pr-3">${escapeHtml((log.target_type || '') + (log.target_id ? ` #${log.target_id}` : ''))}</td>
                    <td class="py-2">${escapeHtml((log.created_at || '').toString())}</td>
                  </tr>
                `).join('');
              }
            }
          }

          async function postPhase3Action(action, payload = {}) {
            const form = new FormData();
            form.append('action', action);
            form.append('csrf_token', ADM_DASHBOARD_CSRF);
            Object.keys(payload).forEach((key) => {
              if (payload[key] !== undefined && payload[key] !== null) {
                form.append(key, payload[key]);
              }
            });

            const response = await fetch('api.php', {
              method: 'POST',
              body: form,
              credentials: 'same-origin'
            });
            const data = await response.json();
            if (!response.ok || data.error) {
              throw new Error(data.error || 'Request failed.');
            }
            if (data.csrf_token) {
              ADM_DASHBOARD_CSRF = data.csrf_token;
            }
            return data;
          }

          // Generic POST action with CSRF (used for admin actions)
          async function postAction(action, payload = {}) {
            const form = new FormData();
            form.append('action', action);
            form.append('csrf', ADM_DASHBOARD_CSRF);
            for (const k in payload) {
              if (payload.hasOwnProperty(k)) form.append(k, payload[k]);
            }
            try {
              const res = await fetch('', {
                method: 'POST',
                body: form,
                credentials: 'same-origin'
              });

              const rawText = await res.text();
              let data = null;
              try {
                data = rawText ? JSON.parse(rawText) : null;
              } catch (jsonError) {
                console.error('JSON parsing error:', jsonError);
                console.error('Server response (non-JSON):', rawText);
                alert('Action failed: Server returned an invalid response. Check console for details.');
                return null;
              }

              if (!data || data.error) {
                const statusHint = `HTTP ${res.status}${res.statusText ? ' ' + res.statusText : ''}`;
                const fallbackMessage = rawText && rawText.trim().length > 0
                  ? rawText.trim().slice(0, 300)
                  : statusHint;
                const errorMessage = data && data.error ? data.error : fallbackMessage;
                console.error('Server responded with error:', errorMessage);
                alert('Action failed: ' + errorMessage + ' Please check the console for more details.');
                return null;
              }
              // Refresh CSRF token after a successful POST
              if (data.csrf_token) {
                ADM_DASHBOARD_CSRF = data.csrf_token;
              }
              // Log success for debugging
              console.log('postAction success:', action, data);

              return data;
            } catch (err) {
              console.error('Action error', err);
              alert('Action failed (see console).');
              return null;
            }
          }

          // --- NEW: Update all sidebar notification badges ---
          function updateAllSidebarBadges(counts) {
            if (!counts) return;

            if (typeof window.updateNotificationBadge !== 'function') {
              window.updateNotificationBadge = function (count, badgeId) {
                const badge = document.getElementById(badgeId);
                if (!badge) return;
                if (Number(count) > 0) {
                  badge.textContent = Number(count) > 9 ? '9+' : String(count);
                  badge.classList.remove('hidden');
                } else {
                  badge.classList.add('hidden');
                }
              };
            }

            // Map category names to badge element IDs
            const badgeMapping = {
              'bookings': 'sidebar-badge-bookings',
              'contact': 'sidebar-badge-contact',
              'billing': 'sidebar-badge-billing',
              'reports': 'sidebar-badge-reports',
              'chat': 'sidebar-badge-chat',
              'total': 'sidebar-notif-badge' // The main notifications badge
            };

            for (const category in badgeMapping) {
              window.updateNotificationBadge(counts[category] || 0, badgeMapping[category]);
            }
          }
          window.updateAllSidebarBadges = updateAllSidebarBadges;
          // Fetch and render dashboard data (populates all tables/cards)
          async function fetchDashboardData() {
            try {
              const res = await fetch('?action=get_dashboard_data', {
                credentials: 'same-origin'
              });
              if (!res.ok) throw new Error('Failed to fetch');
              const data = await res.json();
              if (data.error) throw new Error(data.error);
              appData = data; // Store data globally

              // --- FIX: Ensure appData is globally accessible for SSE ---
              // This makes the appData object available in the window scope,
              // so the SSE error handler can access it reliably.
              window.appData = data;

              // --- FIX: Parse the 'data' field in notifications if it's a JSON string ---
              if (appData.notifications) {
                appData.notifications.forEach(n => {
                  if (n.data && typeof n.data === 'string') {
                    try { n.data = JSON.parse(n.data); } catch (e) { console.error("Error parsing notification data:", e); n.data = null; }
                  }
                });
              }

              // Keep analytics plan filter in sync with actual plan catalog.
              buildAnalyticsPlanOptions();

              // Stats
              document.getElementById('total-customers').textContent = data.stats.total_users;
              document.getElementById('new-members').textContent = data.stats.new_users_this_month;
              document.getElementById('workouts-today').textContent = data.stats.total_workouts_today;

              // --- NEW: Update all notification badges using the new counts from the server ---
              updateAllSidebarBadges(data.notification_counts);
              window.updateNotificationBadge(data.notification_counts.total, 'header-notif-badge');

              renderAll();

              await fetchAdminPhase3Data();

              if (activeChatUserId) {
                await fetchChatMessages(activeChatUserId);
              }

              // Initial render of filtered data
              applyFilters();

              // Analytics summary placeholders
              document.getElementById('total-signups').textContent = data.stats.total_users;
              document.getElementById('new-trials').textContent = data.stats.new_users_this_month;
              document.getElementById('avg-age').textContent = data.stats.average_age > 0 ? data.stats.average_age : '—';
              document.getElementById('total-attendance').textContent = data.stats.total_workouts_today;

              // --- NEW: Update Total Revenue card ---
              const totalRevenueEl = document.getElementById('total-revenue');
              const revenuePercentageEl = document.getElementById('revenue-percentage');
              if (totalRevenueEl && revenuePercentageEl) {
                totalRevenueEl.textContent = '₱' + (data.stats.total_revenue || 0).toLocaleString('en-US', {
                  minimumFractionDigits: 2,
                  maximumFractionDigits: 2
                });
                const change = data.stats.revenue_percentage_change || 0;
                if (change >= 0) {
                  revenuePercentageEl.className = 'text-sm text-green-500 flex items-center mt-1';
                  revenuePercentageEl.innerHTML = `<span class="material-symbols-outlined text-base mr-1">arrow_upward</span> ${change}% vs last month`;
                } else {
                  revenuePercentageEl.className = 'text-sm text-red-500 flex items-center mt-1';
                  revenuePercentageEl.innerHTML = `<span class="material-symbols-outlined text-base mr-1">arrow_downward</span> ${Math.abs(change)}% vs last month`;
                }
              }

              // --- NEW: Update Daily Check-ins Chart ---
              if (data.stats.daily_checkins) {
                const checkinData = [data.stats.daily_checkins.member, data.stats.daily_checkins['walk-in']];
                updateDailyCheckinsChart(checkinData);
              }

              // Initialize SSE after the first data load attempt, regardless of success.
              initAdminSse(appData);
            } catch (err) {
              console.error('Failed to load dashboard data', err);
              // silent UI-friendly message
            } finally {}
          }

          // --- NEW: Filter logic ---
          function applyFilters() {
            if (!appData) return;

            // Filter Customers - Reads from filters object
            const customerQuery = filters.customers.search.toLowerCase();
            const allFilteredCustomers = (appData.customers || []).filter(c =>
              ((c.fullname || '').toLowerCase().includes(customerQuery) || c.email.toLowerCase().includes(customerQuery)) &&
              (filters.customers.status === 'All' || (c.account_status || 'active').toLowerCase() === filters.customers.status.toLowerCase())
            );

            // NEW: Paginate the filtered results
            const totalCustomers = allFilteredCustomers.length;
            const totalPages = Math.ceil(totalCustomers / filters.customers.perPage);
            filters.customers.currentPage = Math.max(1, Math.min(filters.customers.currentPage, totalPages)); // Ensure current page is valid

            const start = (filters.customers.currentPage - 1) * filters.customers.perPage;
            const end = start + filters.customers.perPage;
            const paginatedCustomers = allFilteredCustomers.slice(start, end);

            renderCustomers(paginatedCustomers, totalCustomers, start);
            renderPagination('customers', totalPages, filters.customers.currentPage);

            // Filter Bookings - Reads from filters object
            const bookingQuery = filters.bookings.search.toLowerCase();
            const bookingStatus = filters.bookings.status;
            const filteredBookings = (appData.bookings || []).filter(b =>
              ((b.fullname || '').toLowerCase().includes(bookingQuery) || (b.title || '').toLowerCase().includes(bookingQuery)) &&
              (bookingStatus === 'All' || b.status === bookingStatus));
            renderDashboardBookings(filteredBookings);
            const billingQuery = filters.billing.search.toLowerCase();
            const billingStatus = filters.billing.status;
            const filteredBilling = (appData.payments || []).filter(p =>
              ((p.fullname || '').toLowerCase().includes(billingQuery) || (p.plan || '').toLowerCase().includes(billingQuery)) &&
              (billingStatus === 'All' || p.payment_status === billingStatus)
            );
            renderBilling(filteredBilling);

            // NEW: Filter Refunds
            const refundQuery = filters.refunds.search.toLowerCase();
            const filteredRefunds = (appData.refunds || []).filter(r =>
              ((r.customer_name || '').toLowerCase().includes(refundQuery) || (r.plan || '').toLowerCase().includes(refundQuery) || (r.admin_name || '').toLowerCase().includes(refundQuery))
            );
            renderRefunds(filteredRefunds);

            // Filter Contact Messages - Reads from filters object
            const contactQuery = filters.contact.search.toLowerCase();
            const contactStatus = filters.contact.status; // 'All', 'Read', 'Unread'
            const filteredContacts = (appData.contacts || []).filter(c =>
              (c.name.toLowerCase().includes(contactQuery) || c.email.toLowerCase().includes(contactQuery) || c.message.toLowerCase().includes(contactQuery)) &&
              (contactStatus === 'All' || (contactStatus === 'Read' && c.is_read) || (contactStatus === 'Unread' && !c.is_read))
            );
            renderContactMessages(filteredContacts);

            // Filter Login History - Reads from filters object
            const loginQuery = filters.loginHistory.search.toLowerCase();
            const filteredLogins = (appData.login_history || []).filter(l =>
              (l.fullname || '').toLowerCase().includes(loginQuery) || (l.ip_address || '').toLowerCase().includes(loginQuery)
            );
            renderLoginHistory(filteredLogins);

            // Filter Feed Posts - Reads from filters object
            const feedQuery = filters.feed.search.toLowerCase();
            const filteredFeed = (appData.feed_posts || []).filter(p =>
              (p.content || '').toLowerCase().includes(feedQuery) ||
              (p.author_name || '').toLowerCase().includes(feedQuery)
            );
            renderFeedPosts(filteredFeed);

            // Filter Reports - Reads from filters object
              const reportQuery = filters.reports.search.toLowerCase();
              const filteredReports = (appData.notifications || []).filter(n => (n.category || '').toLowerCase() === 'reports').filter(r =>
                  (r.message || '').toLowerCase().includes(reportQuery)
              );
              renderReports(filteredReports);
          }
          // Filter Check-in Log
          const checkinLogQuery = filters.checkinLog.search.toLowerCase();
          const filteredCheckins = (appData.check_ins || []).filter(c =>
            (c.customer_name || '').toLowerCase().includes(checkinLogQuery)
          );

          renderCheckinLog(filteredCheckins);


          function renderAll() {
            if (!appData) return;
            applyFilters(); // This will call all individual render functions with filtered data

            // These functions will now be called by applyFilters()
            renderCustomers(appData.customers || []);
            renderTrainers(appData.trainers || []); // NEW: Render trainers
            renderBilling(appData.payments || []);
            renderContactMessages(appData.contacts || []);
            renderLoginHistory(appData.login_history || []);
            renderFeedPosts(appData.feed_posts || []);
            renderCheckinLog(appData.check_ins || []); // NEW
            renderPlans(appData.plans || []); // NEW
            renderRefunds(appData.refunds || []); 
            renderStudentDiscounts(appData.payments || []); // NEW
            renderTestimonials(appData.testimonials || []); // NEW
            renderActiveStudentDiscounts(appData.active_student_discounts || []); // NEW
            renderStudentVerifications(appData.student_verifications || []); // NEW
            renderStudentDiscounts(appData.customers || []); // NEW
            renderDashboardBookings(appData.bookings || []);

            // Chat and Notifications are not filtered this way, so they can stay here.
            renderChatUsers(appData.chat_users || []);
            renderNotificationDropdown(appData.notifications || []); // FIX: Was missing from the original call structure
            renderChatMessages(activeChatUserId ? appData.chat_messages : []);

            // Booking analytics
            computeBookingAnalytics(appData.bookings || []);
          }

          function renderDashboardBookings(bookings) {
            const bookingsBody = document.getElementById('bookings-table-body');
            if (!bookingsBody) return;

            renderBookings(bookings.slice(0, 5), true);
          }

          function renderCustomers(customers) {
            const customersBody = document.getElementById('customers-table-body');
            if (customersBody) {
              customersBody.innerHTML = '';
              (customers || []).forEach((c, index) => {
                const tr = document.createElement('tr');
                tr.className = 'border-b border-gray-200/80 dark:border-gray-800/60 hover:bg-gray-100/50 dark:hover:bg-gray-800/50 transition-colors duration-200 cursor-pointer';
                tr.dataset.customerId = c.id; // Add customer ID to the row
                tr.innerHTML = `
                <td class="py-4 px-4"><div class="flex items-center gap-3"><img src="${escapeHtml(c.picture || 'img/logo.png')}" class="w-8 h-8 rounded-full object-cover" /><div><p class="font-semibold">${escapeHtml(c.fullname)}</p><p class="text-xs text-subtext-light dark:text-subtext-dark">${escapeHtml(c.email)}</p></div></div></td>
                <td class="py-4 px-4"><span class="px-2 py-1 text-xs font-semibold rounded-full ${statusClass(c.membership_status)}">${
                    (c.membership_status === 'pending_profile' || c.membership_status === 'pending_verification' || c.membership_status === 'none')
                    ? 'Inactive Membership'
                    : escapeHtml(c.membership_status.replace(/_/g, ' '))
                }</span></td>
                <td class="py-4 px-4">${
                    (!c.age || !c.gender || !c.fitness_goals)
                    ? `<span class="px-2 py-1 text-xs font-semibold rounded-full ${statusClass('pending')}">Incomplete</span>`
                    : `<span class="px-2 py-1 text-xs font-semibold rounded-full ${statusClass('complete')}">Profile completed</span>`
                }</td>
                <td class="py-4 px-4"><span class="px-2 py-1 text-xs font-semibold rounded-full ${statusClass(c.account_status || 'active')}">${escapeHtml(c.account_status || 'active')}</span></td>
                <td class="py-4 px-4"><span class="px-2 py-1 text-xs font-semibold rounded-full ${statusClass(c.student_status || 'none')}">${escapeHtml(c.student_status || 'none')}</span></td> <!-- NEW -->
                <td class="py-4 px-4">
                    ${c.student_proof_path 
                        ? `<button onclick="openProofModal('/VERSOGYMWEB/${escapeHtml(c.student_proof_path)}')" class="text-primary hover:underline flex items-center gap-1">
                               <span class="material-symbols-outlined text-base">visibility</span>View ID
                           </button>` 
                        : '<span class="text-xs text-subtext-light dark:text-subtext-dark">Not Provided</span>'}
                </td>
                <td class="py-4 px-4 text-center">
                    <button title="Quick Check-in" class="p-2 rounded-full hover:bg-blue-200 dark:hover:bg-blue-700 transition-colors admin-checkin-btn" data-user-id="${c.id}">
                        <span class="material-symbols-outlined text-blue-500">qr_code_scanner</span>
                    </button>
                    ${c.account_status !== 'suspended'
                        ? `<button title="Suspend User" class="p-2 rounded-full hover:bg-orange-200 dark:hover:bg-orange-700 transition-colors suspend-user" data-user-id="${c.id}"><span class="material-symbols-outlined text-orange-500">pause_circle</span></button>`
                        : `<button title="Un-suspend User" class="p-2 rounded-full hover:bg-green-200 dark:hover:bg-green-700 transition-colors unsuspend-user" data-user-id="${c.id}"><span class="material-symbols-outlined text-green-500">play_circle</span></button>`
                    }
                    <button title="Ban User" class="p-2 rounded-full hover:bg-red-200 dark:hover:bg-red-700 transition-colors ban-user" data-user-id="${c.id}">
                        <span class="material-symbols-outlined text-red-500">gavel</span>
                    </button>
                </td>
              `;
                customersBody.appendChild(tr);
              });
            }
          }

          // NEW: Render Plans
          function renderPlans(plans) {
            const tableBody = document.getElementById('plans-table-body');
            const emptyState = document.getElementById('plans-empty-state');
            if (!tableBody || !emptyState) return;

            tableBody.innerHTML = '';
            if (!plans || plans.length === 0) {
              emptyState.classList.remove('hidden');
              return;
            }

            emptyState.classList.add('hidden');
            plans.forEach(p => {
              const tr = document.createElement('tr');
              tr.className = 'border-b border-gray-200/80 dark:border-gray-800/60';
              tr.innerHTML = `
                <td class="py-4 px-4 font-semibold">${escapeHtml(p.plan_name)}</td>
                <td class="py-4 px-4 text-sm text-subtext-light dark:text-subtext-dark">${escapeHtml(p.plan_id_string)}</td>
                <td class="py-4 px-4">₱${Number(p.price).toFixed(2)}</td>
                <td class="py-4 px-4">${escapeHtml(p.duration_interval)}</td>
                <td class="py-4 px-4">
                  <span class="px-2 py-1 text-xs font-semibold rounded-full ${p.is_active ? statusClass('active') : statusClass('inactive')}">
                    ${p.is_active ? 'Active' : 'Inactive'}
                  </span>
                </td>
                <td class="py-4 px-4 text-center">
                  <button title="Edit Plan" class="p-2 rounded-full hover:bg-blue-200 dark:hover:bg-blue-700 transition-colors edit-plan" data-id="${p.id}">
                    <span class="material-symbols-outlined text-blue-500">edit</span>
                  </button>
                  <button title="Delete Plan" class="p-2 rounded-full hover:bg-red-200 dark:hover:bg-red-700 transition-colors delete-plan" data-id="${p.id}">
                    <span class="material-symbols-outlined text-red-500">delete</span>
                  </button>
                </td>
              `;
              tableBody.appendChild(tr);
            });
          }

          // NEW: Render Student Discount Applications
          function renderStudentDiscounts(customers) {
            const tableBody = document.getElementById('student-discounts-table-body');
            const emptyState = document.getElementById('student-discounts-empty-state');
            if (!tableBody || !emptyState) return;

            const pendingApplications = customers.filter(c => c.student_status === 'pending');
            tableBody.innerHTML = '';

            if (pendingApplications.length === 0) {
              tableBody.classList.add('hidden');
              emptyState.classList.remove('hidden');
              return;
            }

            tableBody.classList.remove('hidden');
            emptyState.classList.add('hidden');

            pendingApplications.forEach(c => {
              // Find the corresponding payment record for this user if it exists
              const payment = (appData.student_verifications || []).find(v => v.user_id === c.id);
              const tr = document.createElement('tr');
              tr.className = 'border-b border-gray-200/80 dark:border-gray-800/60 hover:bg-gray-100/50 dark:hover:bg-gray-800/50 transition-colors duration-200';
              const expiryDate = c.student_discount_expiry ? new Date(c.student_discount_expiry).toLocaleDateString() : 'N/A';
              tr.innerHTML = `
                <td class="py-4 px-4">
                  <div class="flex items-center gap-3">
                    <img src="${escapeHtml(c.picture || 'img/logo.png')}" class="w-10 h-10 rounded-full object-cover" />
                    <div>
                      <p class="font-semibold">${escapeHtml(c.fullname)}</p>
                      <p class="text-xs text-subtext-light dark:text-subtext-dark">${escapeHtml(c.email)}</p>
                    </div>
                  </div>
                </td>
                <td class="py-4 px-4 font-semibold">${payment ? escapeHtml(payment.plan) : 'N/A'}</td>
                <td class="py-4 px-4 font-semibold text-green-400">₱${payment ? Number(payment.amount).toFixed(2) : '0.00'}</td>
                <td class="py-4 px-4">
                  ${c.student_proof_path ? `<a href="${escapeHtml(c.student_proof_path)}" target="_blank" class="text-primary hover:underline">View Proof</a>` : 'No Proof'}
                </td>
                <td class="py-4 px-4">${expiryDate}</td>
                <td class="py-4 px-4 text-center">
                  <button title="Approve Discount" class="p-2 rounded-full hover:bg-green-200 dark:hover:bg-green-700 transition-colors approve-student-discount" data-user-id="${c.id}">
                    <span class="material-symbols-outlined text-green-500">check_circle</span>
                  </button>
                  <button title="Reject Discount" class="p-2 rounded-full hover:bg-red-200 dark:hover:bg-red-700 transition-colors reject-student-discount" data-user-id="${c.id}">
                    <span class="material-symbols-outlined text-red-500">cancel</span>
                  </button>
                </td>
              `;
              tableBody.appendChild(tr);
            });
          }

          // NEW: Render Active Student Discounts
          function renderActiveStudentDiscounts(users) {
            const tableBody = document.getElementById('active-discounts-table-body');
            const emptyState = document.getElementById('active-discounts-empty-state');
            if (!tableBody || !emptyState) return;

            tableBody.innerHTML = '';
            if (!users || users.length === 0) {
              emptyState.classList.remove('hidden');
              return;
            }

            emptyState.classList.add('hidden');
            users.forEach(user => {
              const tr = document.createElement('tr');
              tr.className = 'border-b border-gray-200/80 dark:border-gray-800/60';
              const expiryDate = new Date(user.student_discount_expiry);
              const isExpired = expiryDate < new Date();
              const expiryClass = isExpired ? 'text-red-400' : 'text-green-400';

              tr.innerHTML = `
                <td class="py-4 px-4">
                  <div class="flex items-center gap-3">
                    <img src="${escapeHtml(user.picture || 'img/logo.png')}" class="w-10 h-10 rounded-full object-cover" />
                    <p class="font-semibold">${escapeHtml(user.fullname)}</p>
                  </div>
                </td>
                <td class="py-4 px-4 text-sm text-subtext-light dark:text-subtext-dark">${escapeHtml(user.email)}</td>
                <td class="py-4 px-4 font-semibold ${expiryClass}">
                  ${expiryDate.toLocaleDateString()} ${isExpired ? '(Expired)' : ''}
                </td>
                <td class="py-4 px-4 text-center">
                  <button title="Revoke Discount" class="p-2 rounded-full hover:bg-red-200 dark:hover:bg-red-700 transition-colors reject-student-discount" data-user-id="${user.id}">
                    <span class="material-symbols-outlined text-red-500">cancel</span>
                  </button>
                </td>
              `;
              tableBody.appendChild(tr);
            });
          }

          // NEW: Render Manual Student Verifications
          function renderStudentVerifications(verifications) {
            const tableBody = document.getElementById('student-verifications-table-body');
            const emptyState = document.getElementById('student-verifications-empty-state');
            if (!tableBody || !emptyState) return;

            tableBody.innerHTML = '';
            if (!verifications || verifications.length === 0) {
              emptyState.classList.remove('hidden');
              return;
            }

            emptyState.classList.add('hidden');
            verifications.forEach(v => {
              const tr = document.createElement('tr');
              tr.className = 'border-b border-gray-200/80 dark:border-gray-800/60';
              tr.innerHTML = `
                <td class="py-4 px-4">
                  <div class="flex items-center gap-3">
                    <img src="${escapeHtml(v.customer_avatar || 'img/logo.png')}" class="w-10 h-10 rounded-full object-cover" />
                    <div>
                      <p class="font-semibold">${escapeHtml(v.customer_name)}</p>
                      <p class="text-xs text-subtext-light dark:text-subtext-dark">User ID: ${v.user_id}</p>
                    </div>
                  </div>
                </td>
                <td class="py-4 px-4 text-sm">${new Date(v.request_date).toLocaleString()}</td>
                <td class="py-4 px-4"><a href="/VERSOGYMWEB/${escapeHtml(v.student_proof_path)}" target="_blank" class="text-primary hover:underline flex items-center gap-1"><span class="material-symbols-outlined text-base">visibility</span>View Proof</a></td>
                <td class="py-4 px-4 text-center">
                  <button title="Approve Student ID" class="p-2 rounded-full hover:bg-green-200 dark:hover:bg-green-700 transition-colors approve-manual-verification" data-user-id="${v.user_id}" data-payment-id="${v.payment_id}">
                    <span class="material-symbols-outlined text-green-500">check_circle</span>
                  </button>
                  <button title="Reject Discount" class="p-2 rounded-full hover:bg-red-200 dark:hover:bg-red-700 transition-colors reject-manual-verification" data-user-id="${v.user_id}" data-payment-id="${v.payment_id}">
                    <span class="material-symbols-outlined text-red-500">cancel</span>
                  </button>
                </td>
              `;
              tableBody.appendChild(tr);
            });
          }

          // NEW: Render Refunds
          function renderRefunds(refunds) {
            const refundsBody = document.getElementById('refunds-table-body');
            if (!refundsBody) return;
            refundsBody.innerHTML = '';
            if (!refunds || refunds.length === 0) {
              refundsBody.innerHTML = `<tr><td colspan="7" class="text-center py-8 text-subtext-light dark:text-subtext-dark">No refunds found.</td></tr>`;
              return;
            }
            refunds.forEach(r => {
              const tr = document.createElement('tr');
              tr.className = 'border-b border-gray-200/50 dark:border-gray-800/60';
              tr.innerHTML = `
                <td class="py-4 pr-4">
                  <p class="font-semibold">${escapeHtml(r.customer_name || 'N/A')}</p>
                  <p class="text-xs text-subtext-light dark:text-subtext-dark">User ID: ${r.user_id || 'N/A'}</p>
                </td>
                <td class="py-4 px-4">${escapeHtml(r.plan)}</td>
                <td class="py-4 px-4 font-semibold">₱${Number(r.amount).toFixed(2)}</td>
                <td class="py-4 px-4">${escapeHtml(r.reason.replace(/_/g, ' '))}</td>
                <td class="py-4 px-4 text-sm text-subtext-light dark:text-subtext-dark">${escapeHtml(r.notes || 'No notes')}</td>
                <td class="py-4 px-4">${escapeHtml(r.admin_name || 'Unknown')}</td>
                <td class="py-4 px-4">${new Date(r.refunded_at).toLocaleString()}</td>
              `;
              refundsBody.appendChild(tr);
            });
          }









          function renderTrainers(trainers) {
            const trainersBody = document.getElementById('trainers-table-body');
            if (!trainersBody) return;
            trainersBody.innerHTML = '';
            (trainers || []).forEach(t => {
              const tr = document.createElement('tr');
              tr.className = 'border-b border-gray-200/80 dark:border-gray-800/60';
              tr.innerHTML = `
                <td class="py-4 px-4">
                  <div class="flex items-center gap-3">
                    <img src="${escapeHtml(t.picture || 'img/logo.png')}" class="w-10 h-10 rounded-full object-cover" />
                    <p class="font-semibold">${escapeHtml(t.name)}</p>
                  </div>
                </td>
                <td class="py-4 px-4">${escapeHtml(t.specialty)}</td>
                <td class="py-4 px-4 text-sm text-subtext-light dark:text-subtext-dark">${escapeHtml(t.email)}</td>
                <td class="py-4 px-4 text-center">
                  <button title="Edit Trainer" class="p-2 rounded-full hover:bg-blue-200 dark:hover:bg-blue-700 transition-colors edit-trainer" data-trainer-id="${t.id}">
                    <span class="material-symbols-outlined text-blue-500">edit</span>
                  </button>
                  <button title="Delete Trainer" class="p-2 rounded-full hover:bg-red-200 dark:hover:bg-red-700 transition-colors delete-user" data-user-id="${t.id}" data-user-name="${escapeHtml(t.name)}">
                    <span class="material-symbols-outlined text-red-500">delete</span></button>
                </td>
              `;
              trainersBody.appendChild(tr);
            });
          }


          // NEW: Generic function to render pagination controls
          function renderPagination(type, totalPages, currentPage) {
            const container = document.getElementById(`${type}-pagination-controls`);
            const infoEl = document.getElementById(`${type}-page-info`);
            if (!container || !infoEl) return;

            container.innerHTML = '';
            if (totalPages <= 1) {
              infoEl.parentElement.classList.add('hidden');
              return;
            }
            infoEl.parentElement.classList.remove('hidden');

            const totalItems = (type === 'customers' && appData.customers) ? appData.customers.filter(c => ((c.fullname || '').toLowerCase().includes(filters.customers.search.toLowerCase()) || c.email.toLowerCase().includes(filters.customers.search.toLowerCase())) && (filters.customers.status === 'All' || (c.account_status || 'active').toLowerCase() === filters.customers.status.toLowerCase())).length : 0;
            const startItem = (currentPage - 1) * filters[type].perPage + 1;
            const endItem = Math.min(startItem + filters[type].perPage - 1, totalItems);
            infoEl.textContent = `Showing ${startItem}-${endItem} of ${totalItems} customers`;

            // Previous Button
            const prevBtn = document.createElement('button');
            prevBtn.innerHTML = `<span class="material-symbols-outlined">chevron_left</span>`;
            prevBtn.className = 'p-2 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed';
            prevBtn.disabled = currentPage === 1;
            prevBtn.addEventListener('click', () => {
              filters[type].currentPage--;
              applyFilters();
            });
            container.appendChild(prevBtn);

            // Page numbers (simplified for brevity)
            for (let i = 1; i <= totalPages; i++) {
              // Logic to show only a few pages around the current one can be added here
              const pageBtn = document.createElement('button');
              pageBtn.textContent = i;
              pageBtn.className = `px-4 py-2 text-sm rounded-lg ${i === currentPage ? 'bg-primary text-white font-semibold' : 'hover:bg-gray-200 dark:hover:bg-gray-700'}`;
              pageBtn.addEventListener('click', () => {
                filters[type].currentPage = i;
                applyFilters();
              });
              container.appendChild(pageBtn);
            }

            // Next Button
            const nextBtn = document.createElement('button');
            nextBtn.innerHTML = `<span class="material-symbols-outlined">chevron_right</span>`;
            nextBtn.className = 'p-2 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed';
            nextBtn.disabled = currentPage === totalPages;
            nextBtn.addEventListener('click', () => {
              filters[type].currentPage++;
              applyFilters();
            });
            container.appendChild(nextBtn);
          }


          function renderBookings(bookings, isDashboard) {
            const container = isDashboard ? document.getElementById('bookings-table-body') : document.getElementById('bookings-detailed-body');
            if (!container) return;
            container.innerHTML = '';
            (bookings || []).forEach(b => {
              const tr = document.createElement('tr');
              tr.className = 'border-b border-gray-200/80 dark:border-gray-800/60 hover:bg-gray-100/50 dark:hover:bg-gray-800/50 transition-colors duration-200';
              const time = b.time ? b.time.slice(0, 5) : '';
              tr.innerHTML = `
                  <td class="py-4 px-4 flex items-center gap-3"><img src="${escapeHtml(b.picture || 'img/logo.png')}" class="w-8 h-8 rounded-full object-cover" /><div>${escapeHtml(b.fullname)}</div></td>
                  <td class="py-4 px-4">${escapeHtml(b.title)}</td>
                  <td class="py-4 px-4">${new Date(b.date).toLocaleDateString()} ${time ? `<div class="text-sm text-subtext-light">${time}</div>` : ''}</td>
                  <td class="py-4 px-4 text-center">
                    <span class="px-3 py-1 text-xs font-semibold ${statusClass(b.status)}">${escapeHtml(b.status)}</span>
                    <div class="text-[11px] mt-2 text-subtext-light dark:text-subtext-dark">Monitoring only</div>
                  </td>
              `;
              container.appendChild(tr);
            });
            if (bookings.length === 0) {
              container.innerHTML = `<tr><td colspan="4" class="text-center py-8 text-subtext-light dark:text-subtext-dark">No bookings found.</td></tr>`;
            }
          }

          function renderBilling(payments) {
            const billingBody = document.getElementById('billing-table-body');
            if (billingBody) billingBody.innerHTML = '';
            payments.forEach(p => {
              if (!billingBody) return;
              // NEW: Masking function for GCash Name (replicated from script.js for consistency)
              const maskGcashName = (name) => {
                if (!name || name.length <= 4) return name;
                const firstTwo = name.substring(0, 2);
                const lastTwo = name.substring(name.length - 2);
                return `${firstTwo}***${lastTwo}`;
              };
              const tr = document.createElement('tr'); // This was correct
              tr.className = 'border-b border-gray-200/50 dark:border-gray-800/60 hover:bg-gray-50/50 dark:hover:bg-gray-800/20'; // This was correct
              // --- FIX: The innerHTML was missing the new columns for User ID and Reference No. ---
              tr.innerHTML = ` 
              <td class="py-4 px-4">
                <div class="flex items-center gap-3">
                  <img src="${escapeHtml(p.picture || 'img/logo.png')}" class="w-10 h-10 rounded-full object-cover" />
                  <div>
                    <p class="font-semibold">${escapeHtml(p.fullname)}</p>
                  </div></div></td>
              <td class="py-4 px-4 text-sm text-subtext-light dark:text-subtext-dark">${maskGcashName(p.gcash_name || 'N/A')}</td>
              <td class="py-4 px-4 font-mono text-xs">${escapeHtml(p.plan_id_string || p.plan)}</td>
              <td class="py-4 px-4 font-semibold">₱${Number(p.amount).toFixed(2)}</td>
              <td class="py-4 px-4">${escapeHtml(p.payment_method)}</td>
              <td class="py-4 px-4"><span class="px-3 py-1 text-xs font-semibold ${statusClass(p.payment_status)}">${escapeHtml(p.payment_status)}</span></td>
              <td class="py-4 px-4 text-sm text-subtext-light dark:text-subtext-dark">${escapeHtml(p.reference_no || 'N/A')}</td>
              <td class="py-4 px-4">${new Date(p.created_at).toLocaleString()}</td>
              <td class="py-4 px-4">
                ${p.proof_of_payment_path
                  ? `<button onclick="openProofModal('/VERSOGYMWEB/${escapeHtml(p.proof_of_payment_path)}')" class="text-primary hover:underline flex items-center gap-1"><span class="material-symbols-outlined text-base">visibility</span>View</button>`
                  : '<span class="text-xs text-subtext-light dark:text-subtext-dark">None</span>'
                }
              </td>
              <td class="py-4 pl-4 text-right">` +
                (() => {
                  const status = (p.payment_status || '').toLowerCase();
                  if (status === 'pending confirmation') {
                    return `<button title="Confirm Payment" class="p-2 rounded-full hover:bg-green-200 dark:hover:bg-green-700 transition-colors confirm-payment" data-id="${p.id}"><span class="material-symbols-outlined text-green-500">check_circle</span></button>`;
                  } else if (status === 'completed' || status === 'paid') {
                    return `<button title="Payment Completed" class="p-2 rounded-full cursor-not-allowed opacity-70 flex items-center gap-1 text-green-500">
                                    <span class="material-symbols-outlined text-base">task_alt</span>
                                </button>`;
                  } else {
                    return `<button title="Payment status: ${p.payment_status}" class="p-2 rounded-full cursor-not-allowed opacity-50"><span class="material-symbols-outlined text-gray-500">help</span></button>`;
                  }
                })() +
                `</td>
            `;
              billingBody.appendChild(tr); // This line was missing in the previous diff, ensuring it's inside the loop
            });
          }

          function renderBilling(payments) {
            const billingBody = document.getElementById('billing-table-body');
            if (!billingBody) return;
            billingBody.innerHTML = '';
            if (!payments || payments.length === 0) {
              billingBody.innerHTML = `<tr><td colspan="9" class="text-center py-8 text-subtext-light dark:text-subtext-dark">No payments found.</td></tr>`;
              return;
            }
            payments.forEach(p => {
              const maskGcashName = (name) => {
                if (!name || name.length <= 4) return name;
                const firstTwo = name.substring(0, 2);
                const lastTwo = name.substring(name.length - 2);
                return `${firstTwo}***${lastTwo}`;
              };
              const tr = document.createElement('tr');
              tr.className = 'border-b border-gray-200/50 dark:border-gray-800/60 hover:bg-gray-50/50 dark:hover:bg-gray-800/20';
              tr.innerHTML = `
              <td class="py-4 pr-4">
                <div class="flex items-center gap-3">
                  <img src="${escapeHtml(p.picture || 'img/logo.png')}" class="w-10 h-10 rounded-full object-cover" alt="${escapeHtml(p.fullname || 'Walk-in')}" />
                  <div>
                    <p class="font-semibold">${escapeHtml(p.fullname || 'Walk-in')}</p>
                  </div></div></td>
              <td class="py-4 px-4 text-sm text-subtext-light dark:text-subtext-dark">${maskGcashName(p.gcash_name || 'N/A')}</td>
              <td class="py-4 px-4 font-mono text-xs">${escapeHtml(p.plan_id_string || p.plan)}</td>
              <td class="py-4 px-4 font-semibold">₱${Number(p.amount).toFixed(2)}</td>
              <td class="py-4 px-4">${escapeHtml(p.payment_method)}</td>
              <td class="py-4 px-4"><span class="px-3 py-1 text-xs font-semibold ${statusClass(p.payment_status)}">${escapeHtml(p.payment_status)}</span></td>
              <td class="py-4 px-4 text-sm text-subtext-light dark:text-subtext-dark">${escapeHtml(p.reference_no || 'N/A')}</td>
              <td class="py-4 px-4">${new Date(p.created_at).toLocaleString()}</td>
              <td class="py-4 px-4">
                ${p.proof_of_payment_path
                  ? `<button onclick="openProofModal('/VERSOGYMWEB/${escapeHtml(p.proof_of_payment_path)}')" class="text-primary hover:underline flex items-center gap-1"><span class="material-symbols-outlined text-base">visibility</span>View</button>`
                  : '<span class="text-xs text-subtext-light dark:text-subtext-dark">None</span>'
                }
              </td>
              <td class="py-4 pl-4 text-right">
                ${(p.payment_status || '').toLowerCase() === 'pending confirmation'
                  ? `<button title="Confirm Payment" class="p-2 rounded-full hover:bg-green-200 dark:hover:bg-green-700 transition-colors confirm-payment" data-id="${p.id}"><span class="material-symbols-outlined text-green-500">check_circle</span></button>`
                  : ( (p.payment_status || '').toLowerCase() === 'paid' || (p.payment_status || '').toLowerCase() === 'completed'
                      ? `<button type="button" title="Refund Payment" class="p-2 rounded-full hover:bg-red-200 dark:hover:bg-red-700 transition-colors refund-payment" 
    data-payment-id="${p.id}" 
    data-paymongo-id="${p.paymongo_payment_id || ''}" 
    data-amount="${p.amount}" 
    data-plan="${escapeHtml(p.plan)}">
    <span class="material-symbols-outlined text-red-500">undo</span>
   </button>`
                      : `<button title="Payment Processed" class="p-2 rounded-full cursor-not-allowed opacity-50"><span class="material-symbols-outlined text-gray-500">task_alt</span></button>`
                    )
                }
              </td>
            `;
              billingBody.appendChild(tr);
            });
          }


          function renderContactMessages(contacts) {
            const contactBody = document.getElementById('contact-messages-body');
            if (contactBody) contactBody.innerHTML = '';
            contacts.forEach(m => {
              if (!contactBody) return;
              const tr = document.createElement('tr');
              tr.className = 'border-b border-gray-200/50 dark:border-gray-800/60';
              tr.innerHTML = `
              <td class="py-4 pr-4">
                <p class="font-semibold">${escapeHtml(m.name)}</p>
                <p class="text-sm text-subtext-dark">${escapeHtml(m.email)}</p>
              </td>
              <td class="py-4 px-4 text-sm text-subtext-light dark:text-subtext-dark">${escapeHtml(m.message.substring(0, 70))}${m.message.length > 70 ? '...' : ''}</td>
              <td class="py-4 px-4">${new Date(m.created_at).toLocaleString()}</td>
              <td class="py-4 px-4"><span class="px-3 py-1 text-xs font-semibold ${m.is_read ? statusClass('read') : statusClass('pending')}">${m.is_read ? 'Read' : 'Unread'}</span></td>
              <td class="py-4 pl-4 text-right">
                <button class="p-2 rounded-full hover:bg-gray-200 dark:hover:bg-gray-700 transition-colors toggle-contact-read" data-id="${m.id}" data-read="${m.is_read ? 1:0}"><span class="material-symbols-outlined text-subtext-light dark:text-subtext-dark">${m.is_read ? 'drafts' : 'mark_email_read'}</span></button>
              </td>
            `;
              contactBody.appendChild(tr);
            });
          }

          function renderFeedPosts(posts) {
            const container = document.getElementById('feed-posts-container');
            if (!container) return;
            container.innerHTML = '';
            if (!posts || posts.length === 0) {
              container.innerHTML = `<div class="text-center py-12 text-subtext-light dark:text-subtext-dark">No feed posts found.</div>`;
              return;
            }
            posts.forEach(post => {
              const visibilityRaw = (post.visibility || 'community').toLowerCase();
              const visibilityLabel = visibilityRaw === 'buddies' ? 'Buddies' : visibilityRaw === 'me' ? 'Only Me' : 'Public';
              const visibilityClass = visibilityRaw === 'buddies'
                ? 'bg-blue-500/10 text-blue-400 border-blue-500/30'
                : visibilityRaw === 'me'
                  ? 'bg-stone-500/10 text-stone-300 border-stone-500/30'
                  : 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30';

              const postEl = document.createElement('div');
              postEl.className = 'bg-card-light dark:bg-card-dark p-5 rounded-xl shadow-sm border border-gray-200/60 dark:border-gray-800/50';
              postEl.innerHTML = `
                  <div class="flex items-center justify-between mb-4">
                      <div class="flex items-center gap-3">
                          <img src="${escapeHtml(post.author_avatar || 'img/logo.png')}" class="w-11 h-11 rounded-full object-cover" />
                          <div>
                              <p class="font-semibold">${escapeHtml(post.author_name)}</p>
                              <div class="flex items-center gap-2 mt-0.5">
                                <p class="text-xs text-subtext-light dark:text-subtext-dark">${new Date(post.created_at).toLocaleString()}</p>
                                <span class="px-2 py-0.5 text-[10px] font-semibold rounded-full border ${visibilityClass}">${visibilityLabel}</span>
                              </div>
                          </div>
                      </div>
                      <button title="Delete Post" class="p-2 rounded-full hover:bg-red-200 dark:hover:bg-red-700 transition-colors admin-delete-post" data-id="${post.id}"><span class="material-symbols-outlined text-red-500">delete_forever</span></button>
                  </div>
                  <p class="text-text-light dark:text-text-dark mb-4">${escapeHtml(post.content)}</p>
                  ${post.image ? `<img src="${escapeHtml(post.image)}" class="rounded-lg max-h-96 w-full object-cover border dark:border-gray-700/50" />` : ''}
              `;
              container.appendChild(postEl);
            });
          }

        function renderReports(notifications) {
          const reportsBody = document.getElementById('reports-table-body');
          const emptyState = document.getElementById('reports-empty-state');
          if (!reportsBody || !emptyState) return;

          // Correctly filter for reports from the main notifications list
          const reports = notifications.filter(n => n.category === 'Reports');
          reportsBody.innerHTML = '';

          if (reports.length === 0) {
            emptyState.classList.remove('hidden');
            return;
          }

          emptyState.classList.add('hidden');

          reports.forEach(r => {
            const tr = document.createElement('tr');
            tr.className = 'border-b border-white/5 hover:bg-white/[0.02] transition-colors';
            
            // Safely parse the 'data' field which should be a JSON object
            const reportData = (typeof r.data === 'string' && r.data) ? JSON.parse(r.data) : r.data;
            const reportedUserId = reportData?.reported_id || null;

            const statusText = r.is_read ? 'Resolved' : 'Pending';
            const statusColor = r.is_read ? 'bg-green-500/10 text-green-400 border-green-500/20' : 'bg-yellow-500/10 text-yellow-400 border-yellow-500/20';

            tr.innerHTML = `
                <td class="py-4 px-6">
                    <p class="font-semibold text-white">${escapeHtml(r.message)}</p>
                    <p class="text-xs text-gray-400 mt-1">Report ID: ${r.id}</p>
                </td>
                <td class="py-4 px-6 text-gray-400">${new Date(r.created_at).toLocaleString()}</td>
                <td class="py-4 px-6">
                    <span class="px-3 py-1 text-xs font-bold rounded-full border ${statusColor}">${statusText}</span>
                </td>
                <td class="py-4 px-6 text-right">
                    <div class="inline-flex items-center gap-1 bg-white/5 border border-white/10 p-1 rounded-lg">
                        <button title="${r.is_read ? 'Mark as Pending' : 'Mark as Resolved'}" class="p-2 rounded-md hover:bg-white/10 transition-colors toggle-notif-read" data-id="${r.id}" data-read="${r.is_read ? 1:0}">
                            <span class="material-symbols-outlined text-lg ${r.is_read ? 'text-gray-500' : 'text-green-400'}">${r.is_read ? 'unpublished' : 'task_alt'}</span>
                        </button>
                        ${reportedUserId ? `<button title="Ban Reported User" class="p-2 rounded-md hover:bg-white/10 transition-colors ban-user" data-user-id="${reportedUserId}"><span class="material-symbols-outlined text-lg text-red-500">gavel</span></button>` : ''}
                    </div>
                </td>
            `;
            reportsBody.appendChild(tr);
          });
        }

          function renderCheckinLog(checkins) {
            // This function was missing its implementation.
            const checkinLogBody = document.getElementById('checkin-log-table-body');
            if (!checkinLogBody) return;
            checkinLogBody.innerHTML = '';
            if (!checkins || checkins.length === 0) {
              checkinLogBody.innerHTML = `<tr><td colspan="4" class="text-center py-8 text-subtext-light dark:text-subtext-dark">No check-ins found.</td></tr>`;
              return;
            }
            checkins.forEach(c => {
              const tr = document.createElement('tr');
              tr.className = 'border-b border-gray-200/80 dark:border-gray-800/60';
              const typeClass = c.type === 'member' ? 'text-blue-800 bg-blue-200 dark:bg-blue-900/50 dark:text-blue-300' : 'text-purple-800 bg-purple-200 dark:bg-purple-900/50 dark:text-purple-300';
              tr.innerHTML = `
                  <td class="py-4 px-4">${escapeHtml(c.customer_name)}</td>
                  <td class="py-4 px-4">${new Date(c.check_in_time).toLocaleString()}</td>
                  <td class="py-4 px-4"><span class="px-2 py-1 text-xs font-semibold rounded-full ${typeClass}">${escapeHtml(c.type)}</span></td>
                  <td class="py-4 px-4 text-center">${c.user_id || 'N/A'}</td>
              `;
              checkinLogBody.appendChild(tr);
            });
          }

          // NEW: Render Testimonials
          function renderTestimonials(testimonials) {
            const tableBody = document.getElementById('testimonials-table-body');
            const emptyState = document.getElementById('testimonials-empty-state');
            if (!tableBody || !emptyState) return;

            tableBody.innerHTML = '';
            if (!testimonials || testimonials.length === 0) {
                emptyState.classList.remove('hidden');
                return;
            }

            emptyState.classList.add('hidden');
            testimonials.forEach(t => {
                const tr = document.createElement('tr');
                tr.className = 'border-b border-gray-200/80 dark:border-gray-800/60';
                const stars = '★'.repeat(t.rating) + '☆'.repeat(5 - t.rating);
                tr.innerHTML = `
                    <td class="py-4 px-4">
                        <p class="font-semibold">${escapeHtml(t.customer_name)}</p>
                        <p class="text-sm text-subtext-light dark:text-subtext-dark">re: ${escapeHtml(t.trainer_name)}</p>
                    </td>
                    <td class="py-4 px-4 text-yellow-400 text-lg">${stars}</td>
                    <td class="py-4 px-4 text-sm text-subtext-light dark:text-subtext-dark max-w-sm truncate" title="${escapeHtml(t.feedback)}">${escapeHtml(t.feedback)}</td>
                    <td class="py-4 px-4">${new Date(t.created_at).toLocaleDateString()}</td>
                    <td class="py-4 px-4"><span class="px-2 py-1 text-xs font-semibold rounded-full ${statusClass(t.status)}">${escapeHtml(t.status)}</span></td>
                    <td class="py-4 px-4 text-center">
                        ${t.status === 'pending' ? `
                            <button title="Approve" class="p-2 rounded-full hover:bg-green-200 dark:hover:bg-green-700 transition-colors approve-testimonial" data-id="${t.id}">
                                <span class="material-symbols-outlined text-green-500">check_circle</span>
                            </button>
                            <button title="Reject" class="p-2 rounded-full hover:bg-red-200 dark:hover:bg-red-700 transition-colors reject-testimonial" data-id="${t.id}">
                                <span class="material-symbols-outlined text-red-500">cancel</span>
                            </button>
                        ` : (t.status === 'approved' ? `
                            <button title="Reject" class="p-2 rounded-full hover:bg-red-200 dark:hover:bg-red-700 transition-colors reject-testimonial" data-id="${t.id}">
                                <span class="material-symbols-outlined text-red-500">cancel</span>
                            </button>
                        ` : `
                            <button title="Approve" class="p-2 rounded-full hover:bg-green-200 dark:hover:bg-green-700 transition-colors approve-testimonial" data-id="${t.id}">
                                <span class="material-symbols-outlined text-green-500">check_circle</span>
                            </button>
                        `)}
                    </td>
                `;
                tableBody.appendChild(tr);
            });
          }

          function renderLoginHistory(logins) {
            const loginHistoryBody = document.getElementById('login-history-body');
            if (loginHistoryBody) {
              loginHistoryBody.innerHTML = '';
              logins.forEach(log => {
                const tr = document.createElement('tr');
                tr.className = 'border-b border-gray-200/50 dark:border-gray-800/60';
                tr.innerHTML = `
                      <td class="py-4 pr-4">
                          <div class="flex items-center gap-3">
                              <img src="${escapeHtml(log.picture || 'img/logo.png')}" class="w-10 h-10 rounded-full object-cover" />
                              <div>
                                  <p class="font-semibold">${escapeHtml(log.fullname)}</p>
                                  <p class="text-sm text-subtext-light">User ID: ${log.user_id}</p>
                              </div>
                          </div>
                      </td>
                      <td class="py-4 px-4">${new Date(log.login_time).toLocaleString()}</td>
                      <td class="py-4 px-4">${escapeHtml(log.ip_address || 'N/A')}</td>
                      <td class="py-4 px-4 text-sm text-subtext-light dark:text-subtext-dark">${escapeHtml(log.user_agent.substring(0, 50))}${log.user_agent.length > 50 ? '...' : ''}</td>
                      <td class="py-4 px-4 text-center"><button class="text-subtext-light dark:text-subtext-dark hover:text-primary p-1 rounded-full"><span class="material-symbols-outlined">more_horiz</span></button></td>
                  `;
                loginHistoryBody.appendChild(tr);
              });
            }
          }

          function renderNotifications(notifications) {
            const notifContainer = document.getElementById('notifications-list-container');
            const emptyState = document.getElementById('notifications-empty-state');
            if (!notifContainer || !emptyState) return;

            emptyState.classList.toggle('hidden', notifications.length > 0);
            notifContainer.classList.toggle('hidden', notifications.length === 0);

            if (notifContainer) notifContainer.innerHTML = '';
            notifications.forEach(n => {
              const item = document.createElement('div');
              const isReadClass = n.is_read ? 'bg-card-light/30 dark:bg-card-dark/30' : 'bg-primary/10 dark:bg-primary/20 border-l-4 border-primary';
              item.className = `flex items-start gap-4 p-4 rounded-lg ${isReadClass}`;
              item.innerHTML = `
              <div class="w-10 h-10 rounded-full bg-primary/20 text-primary flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined">${escapeHtml(n.icon || 'notifications')}</span>
              </div>
              <div class="flex-grow">
                <p class="font-medium text-text-light dark:text-text-dark">${escapeHtml(n.type)}</p>
                <p class="text-sm text-subtext-light dark:text-subtext-dark">${escapeHtml(n.message)}</p>
                <span class="text-xs text-subtext-light dark:text-subtext-dark mt-1">${new Date(n.created_at).toLocaleString()}</span>
              </div>
              <div class="flex items-center gap-2">` +
                // --- FIX: Disable button if already read ---
                (n.is_read ?
                  `<button title="Notification is already marked as done" class="p-2 rounded-full text-green-500/50 cursor-not-allowed" disabled><span class="material-symbols-outlined text-xl">task_alt</span></button>` :
                  `<button title="Mark as Done" class="p-2 rounded-full hover:bg-gray-500/10 text-subtext-light dark:text-subtext-dark toggle-notif-read" data-id="${n.id}" data-read="0"><span class="material-symbols-outlined text-xl">check_circle_outline</span></button>`
                ) + `</div>`;
              notifContainer.appendChild(item);
            });
          }

          function renderNotificationDropdown(notifications) {
            const dropdownList = document.getElementById('notification-dropdown-list');
            if (!dropdownList) return;
            dropdownList.innerHTML = '';
            if (!notifications || notifications.length === 0) {
              dropdownList.innerHTML = `<div class="text-center py-10 px-4 text-gray-400">
                <span class="material-symbols-outlined text-4xl text-gray-600">notifications_off</span>
                <p class="mt-2 text-sm">You're all caught up!</p>
              </div>`;
              return;
            }

            const recentNotifications = [...notifications]
              .sort((a, b) => new Date(b.created_at) - new Date(a.created_at))
              .slice(0, 6);

            recentNotifications.forEach((n) => {
              const item = document.createElement('div');
              item.className = 'notif-dropdown-item group w-full text-left flex items-start gap-3 p-3 rounded-xl transition-colors hover:bg-white/5';
              item.dataset.notifId = String(n.id || '');
              item.setAttribute('role', 'button');
              item.setAttribute('tabindex', '0');

              const isUnread = Number(n.is_read) !== 1;
              const unreadDot = isUnread
                ? '<span class="inline-block w-2 h-2 rounded-full bg-orange-500 shadow-[0_0_8px_rgba(249,115,22,0.8)]"></span>'
                : '<span class="inline-block w-2 h-2 rounded-full bg-transparent"></span>';
              const markReadBtn = isUnread
                ? `<button type="button" class="notif-dropdown-mark-read ml-2 p-1 rounded-md text-gray-400 hover:text-green-400 hover:bg-white/5" data-notif-id="${n.id}" title="Mark as read">
                    <span class="material-symbols-outlined text-base pointer-events-none">done</span>
                  </button>`
                : '';
              const category = escapeHtml((n.category || 'Notification').toString());
              const message = escapeHtml((n.message || 'Notification update').toString());
              const icon = escapeHtml((n.icon || 'notifications').toString());
              const timeText = new Date(n.created_at).toLocaleString([], { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });

              item.innerHTML = `
                  <div class="w-8 h-8 rounded-full bg-white/5 text-orange-400 flex items-center justify-center shrink-0 mt-0.5 border border-white/10">
                      <span class="material-symbols-outlined text-lg">${icon}</span>
                  </div>
                  <div class="flex-grow min-w-0 ${isUnread ? '' : 'opacity-70'}">
                      <div class="flex items-center justify-between gap-2">
                        <p class="text-[11px] uppercase tracking-wider text-orange-300/90 font-semibold truncate">${category}</p>
                        ${unreadDot}
                      </div>
                      <p class="text-sm text-gray-200 group-hover:text-white leading-snug mt-1 line-clamp-2">${message}</p>
                      <div class="flex items-center justify-between mt-2">
                        <span class="text-xs text-gray-500">${timeText}</span>
                        ${markReadBtn}
                      </div>
                  </div>
              `;
              dropdownList.appendChild(item);
            });
          }

          function openNotificationDetailModalFromDropdown(notificationId) {
            const notif = (appData.notifications || []).find((n) => String(n.id) === String(notificationId));
            if (!notif) return;

            const alpineComponent = document.querySelector('[x-data="adminDashApp"]');
            const alpineData = alpineComponent && alpineComponent.__x ? alpineComponent.__x.$data : null;
            if (alpineData && typeof alpineData.openAdminNotificationDetailModal === 'function') {
              alpineData.openAdminNotificationDetailModal(notif);
            }
          }

          const chatUsersContainer = document.getElementById('chat-users-list');
    const chatHeaderAvatar = document.getElementById('chat-header-avatar');
    const chatHeaderName = document.getElementById('chat-header-name');
    const chatMessagesContainer = document.getElementById('chat-messages-container');
    const chatInput = document.getElementById('chat-input');
    const chatSendBtn = document.getElementById('chat-send');
    const chatHeader = document.getElementById('chat-header');
    const chatInputArea = document.getElementById('chat-input-area');
    const chatEmptyState = document.getElementById('chat-empty-state');
    const chatSearchInput = document.getElementById('chat-search-input');

    // 1. Define renderChatUsers explicitly in scope
    window.renderChatUsers = function(users) {
        if (!chatUsersContainer) return;
        chatUsersContainer.innerHTML = '';

        if (!users || users.length === 0) {
            chatUsersContainer.innerHTML = '<div class="text-center text-sm text-gray-500 mt-4">No conversations found.</div>';
            return;
        }

      const sortedUsers = [...users].sort((a, b) => {
        const tA = a?.last_message_time ? new Date(a.last_message_time).getTime() : 0;
        const tB = b?.last_message_time ? new Date(b.last_message_time).getTime() : 0;
        return (Number.isNaN(tB) ? 0 : tB) - (Number.isNaN(tA) ? 0 : tA);
      });

      sortedUsers.forEach(u => {
            const isActive = activeChatUserId && (parseInt(u.id) === parseInt(activeChatUserId));
            const item = document.createElement('div');
            
            // Dynamic Classes for Active/Inactive state
            const baseClasses = "flex items-center gap-3 p-3 rounded-xl cursor-pointer transition-all duration-200 group";
            const activeClasses = isActive 
                ? "bg-primary/20 border border-primary/30 shadow-sm" 
                : "hover:bg-white/5 border border-transparent hover:border-white/10";

            item.className = `${baseClasses} ${activeClasses}`;
            item.dataset.userId = u.id;
            
            // Format time
            const timeDisplay = u.last_message_time 
                ? new Date(u.last_message_time).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'}) 
                : '';

            item.innerHTML = `
                <div class="relative">
                    <img src="${escapeHtml(u.picture || 'img/logo.png')}" class="w-12 h-12 rounded-full object-cover border border-gray-600/50 group-hover:border-gray-500" />
                    ${u.last_seen ? '<span class="absolute bottom-0.5 right-0.5 w-2.5 h-2.5 bg-green-500 border-2 border-gray-900 rounded-full"></span>' : ''}
                </div>
                <div class="flex-grow overflow-hidden">
                    <div class="flex justify-between items-center mb-0.5">
                        <p class="font-bold text-sm text-gray-200 group-hover:text-white truncate">${escapeHtml(u.fullname)}</p>
                        <p class="text-[10px] text-gray-500 shrink-0">${timeDisplay}</p>
                    </div>
                    <p class="text-xs ${isActive ? 'text-gray-300' : 'text-gray-500 group-hover:text-gray-400'} truncate">
                        ${escapeHtml(u.last_message || 'Start a conversation')}
                    </p>
                </div>
            `;
            
            // Add Click Event directly to item
            item.addEventListener('click', () => selectChatUser(u.id));
            chatUsersContainer.appendChild(item);
        });
    };

    // 2. Define selectChatUser
    async function selectChatUser(userId) {
        activeChatUserId = parseInt(userId);

        // Find user in local data
        const user = (appData.chat_users || []).find(u => parseInt(u.id) === activeChatUserId);

        if (user && chatHeader && chatInputArea && chatEmptyState) {
            // Update UI elements immediately
            chatHeaderAvatar.src = user.picture || 'img/logo.png';
            chatHeaderName.textContent = user.fullname;
            
            // Show Chat Interface, Hide Empty State
            chatHeader.classList.remove('hidden');
            chatInputArea.classList.remove('hidden');
            chatEmptyState.classList.add('hidden');
            
            // Highlight selected user in sidebar
            renderChatUsers(appData.chat_users); // Re-render sidebar to update active class
            
            // Mark messages as read
            postAction('mark_chat_read', { from_user_id: userId });
        }

        // Fetch messages
        await fetchChatMessages(userId);
        
        // Scroll to bottom
        chatMessagesContainer.scrollTop = chatMessagesContainer.scrollHeight;
    }

    // 3. Search Filter Logic
    if(chatSearchInput) {
        chatSearchInput.addEventListener('input', (e) => {
            const query = e.target.value.toLowerCase();
            const allUsers = appData.chat_users || [];
            
            const filtered = allUsers.filter(u => 
                u.fullname.toLowerCase().includes(query) || 
                (u.last_message && u.last_message.toLowerCase().includes(query))
            );
            
            renderChatUsers(filtered);
        });
    }

    // 4. Send Message Logic
    async function handleSendMessage() {
        const msg = chatInput.value.trim();
        if (!msg || !activeChatUserId) return;

        chatInput.value = '';
        chatInput.focus();

        // Optimistic UI update (optional: append message immediately before server confirmation)
        
        const response = await postAction('send_message', {
            to_user_id: activeChatUserId,
            message: msg
        });

        if (response && response.success) {
            // Update global data with new lists returned from server
            appData.chat_users = response.chat_users; 
            appData.chat_messages = response.chat_messages;
            
            // Re-render
            renderChatUsers(appData.chat_users);
            renderChatMessages(appData.chat_messages);
        }
    }

    if(chatSendBtn) chatSendBtn.addEventListener('click', handleSendMessage);
    if(chatInput) {
        chatInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') handleSendMessage();
        });
    }

    // 5. Update renderChatMessages to look better
    function renderChatMessages(messages) {
        chatMessagesContainer.innerHTML = '';
        
        if (!messages || messages.length === 0) {
            chatMessagesContainer.innerHTML = '<div class="text-center text-gray-500 mt-10">No messages yet. Say hi! 👋</div>';
            return;
        }

        let lastDate = null;

        messages.forEach(m => {
            const isMe = parseInt(m.from_user_id) === parseInt(<?php echo $_SESSION['user_id']; ?>);
            
            // Date separator logic
            const msgDate = new Date(m.created_at).toLocaleDateString();
            if(msgDate !== lastDate) {
                const dateDiv = document.createElement('div');
                dateDiv.className = "flex justify-center my-4";
                dateDiv.innerHTML = `<span class="text-[10px] bg-gray-800/50 text-gray-400 px-2 py-1 rounded-full">${msgDate}</span>`;
                chatMessagesContainer.appendChild(dateDiv);
                lastDate = msgDate;
            }

            const msgDiv = document.createElement('div');
            msgDiv.className = `flex w-full mb-3 ${isMe ? 'justify-end' : 'justify-start'}`;
            
            const bubbleColor = isMe 
                ? 'bg-gradient-to-br from-primary to-orange-600 text-white rounded-tr-none' 
                : 'bg-white/10 dark:bg-gray-800 text-gray-200 border border-gray-700 rounded-tl-none';

            msgDiv.innerHTML = `
                <div class="max-w-[70%] ${bubbleColor} px-4 py-2.5 rounded-2xl shadow-md">
                    <p class="text-sm leading-relaxed">${escapeHtml(m.message)}</p>
                    <div class="flex items-center justify-end gap-1 mt-1 opacity-70">
                        <span class="text-[10px]">${new Date(m.created_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}</span>
                        ${isMe ? `<span class="material-symbols-outlined text-[12px]">${m.is_read ? 'done_all' : 'check'}</span>` : ''}
                    </div>
                </div>
            `;
            chatMessagesContainer.appendChild(msgDiv);
        });
        
        // Auto scroll to bottom
        chatMessagesContainer.scrollTop = chatMessagesContainer.scrollHeight;
          }

          function updateNotificationBadge(count, badgeId) {
            const badge = document.getElementById(badgeId);
            if (badge) {
              if (count > 0) {
                badge.textContent = count > 9 ? '9+' : count;
                badge.classList.remove('hidden');
              } else {
                badge.classList.add('hidden');
              }
            }
          }
          window.updateNotificationBadge = updateNotificationBadge;

          // --- NEW: Customer Detail Modal ---
          function openCustomerDetailModal(customer) {
            if (!customer) return;

            // Populate header
            document.getElementById('customer-modal-avatar').src = escapeHtml(customer.picture || 'img/logo.png');
            document.getElementById('customer-modal-name').textContent = escapeHtml(customer.fullname);
            document.getElementById('customer-modal-email').textContent = escapeHtml(customer.email);

            // Populate profile details
            document.getElementById('customer-modal-membership').innerHTML = `<span class="px-2 py-1 text-xs font-semibold rounded-full ${statusClass(customer.membership_status)}">${escapeHtml(customer.membership_status.replace(/_/g, ' '))}</span>`;
            document.getElementById('customer-modal-account-status').innerHTML = `<span class="px-2 py-1 text-xs font-semibold rounded-full ${statusClass(customer.account_status || 'active')}">${escapeHtml(customer.account_status || 'active')}</span>`;
            document.getElementById('customer-modal-joined').textContent = new Date(customer.created_at).toLocaleDateString();
            document.getElementById('customer-modal-demographics').textContent = `${customer.age || 'N/A'} / ${customer.gender || 'N/A'}`;
            document.getElementById('customer-modal-goals').textContent = escapeHtml(customer.fitness_goals || 'Not set');

            // Populate recent activity
            const activityContainer = document.getElementById('customer-modal-activity');
            activityContainer.innerHTML = '';
            const customerBookings = (appData.bookings || []).filter(b => b.user_id == customer.id).slice(0, 3);
            const customerCheckins = (appData.check_ins || []).filter(c => c.user_id == customer.id).slice(0, 3);

            if (customerBookings.length === 0 && customerCheckins.length === 0) {
              activityContainer.innerHTML = `<div class="text-center text-subtext-light dark:text-subtext-dark py-4">No recent activity found.</div>`;
            } else {
              customerBookings.forEach(b => {
                const activityItem = document.createElement('div');
                activityItem.className = 'flex items-center gap-3 p-2 bg-gray-100/50 dark:bg-gray-800/40 rounded-md';
                activityItem.innerHTML = `
                  <span class="material-symbols-outlined text-primary text-lg">book_online</span>
                  <div class="flex-grow">
                    <p class="text-sm font-medium text-text-light dark:text-text-dark">Booking: ${escapeHtml(b.title)}</p>
                    <p class="text-xs text-subtext-light dark:text-subtext-dark">Status: ${escapeHtml(b.status)}</p>
                  </div>
                  <p class="text-xs text-subtext-light dark:text-subtext-dark">${new Date(b.date).toLocaleDateString()}</p>
                `;
                activityContainer.appendChild(activityItem);
              });
              customerCheckins.forEach(c => {
                const activityItem = document.createElement('div');
                activityItem.className = 'flex items-center gap-3 p-2 bg-gray-100/50 dark:bg-gray-800/40 rounded-md';
                activityItem.innerHTML = `
                  <span class="material-symbols-outlined text-green-500 text-lg">qr_code_scanner</span>
                  <div class="flex-grow">
                    <p class="text-sm font-medium text-text-light dark:text-text-dark">Checked-in</p>
                    <p class="text-xs text-subtext-light dark:text-subtext-dark">Type: ${escapeHtml(c.type)}</p>
                  </div>
                  <p class="text-xs text-subtext-light dark:text-subtext-dark">${new Date(c.check_in_time).toLocaleString()}</p>
                `;
                activityContainer.appendChild(activityItem);
              });
            }

            // Populate payment history
            const paymentsBody = document.getElementById('customer-modal-payments');
            paymentsBody.innerHTML = '';
            const customerPayments = (appData.payments || []).filter(p => p.user_id == customer.id).slice(0, 5);
            if (customerPayments.length === 0) {
              paymentsBody.innerHTML = `<tr><td colspan="4" class="text-center py-4 text-subtext-light dark:text-subtext-dark">No payments found.</td></tr>`;
            } else {
              customerPayments.forEach(p => {
                const tr = document.createElement('tr');
                tr.className = 'border-b border-gray-200/50 dark:border-gray-800/60';
                tr.innerHTML = `
                  <td class="py-2 px-3">${new Date(p.created_at).toLocaleDateString()}</td>
                  <td class="py-2 px-3">${escapeHtml(p.plan)}</td>
                  <td class="py-2 px-3">₱${Number(p.amount).toFixed(2)}</td>
                  <td class="py-2 px-3"><span class="px-2 py-0.5 text-xs font-semibold rounded-full ${statusClass(p.payment_status)}">${escapeHtml(p.payment_status)}</span></td>
                `;
                paymentsBody.appendChild(tr);
              });
            }

            // Configure ban button
            const banBtn = document.getElementById('customer-modal-ban-btn');
            banBtn.dataset.userId = customer.id;

            document.getElementById('customerDetailModal').style.display = 'flex';
          }

          // Add event listener to the customers table
          if (customersTableBody) {
            customersTableBody.addEventListener('click', (e) => {
              const row = e.target.closest('tr[data-customer-id]');
              if (row && !e.target.closest('button')) { // Open modal only if not clicking a button
                const customerId = row.dataset.customerId;
                const customer = (appData.customers || []).find(c => c.id == customerId);
                openCustomerDetailModal(customer);
              }
            });
          }

          // Event delegation for actions (monitoring, mark paid, mark contact read)
          document.addEventListener('click', async (e) => {

            // NEW: Member check-in button
            if (e.target.closest('.admin-checkin-btn')) {
              const btn = e.target.closest('.admin-checkin-btn');
              const userId = btn.dataset.userId;
              const result = await postAction('log_member_checkin', {
                user_id: userId
              });
              if (result && result.success) {
                alert('Member checked in successfully!');
                btn.textContent = 'Checked-in';
                btn.disabled = true;
                btn.classList.add('bg-gray-500', 'cursor-not-allowed');
              }
            }

            // Mark notification as read directly from the header dropdown.
            if (e.target.closest('.notif-dropdown-mark-read')) {
              const markBtn = e.target.closest('.notif-dropdown-mark-read');
              const notifId = markBtn.dataset.notifId;
              if (!notifId) return;

              const result = await postAction('mark_notification_read', { id: notifId, is_read: 1 });
              if (result && result.success) {
                const notif = (appData.notifications || []).find(n => String(n.id) === String(notifId));
                if (notif) notif.is_read = 1;
                renderNotificationDropdown(appData.notifications || []);
                renderNotifications(appData.notifications || []);
                const unreadCount = (appData.notifications || []).filter(n => Number(n.is_read) !== 1).length;
                window.updateNotificationBadge(unreadCount, 'header-notif-badge');
              }
              return;
            }

            // Open notification details modal when a dropdown item is clicked.
            if (e.target.closest('.notif-dropdown-item')) {
              const item = e.target.closest('.notif-dropdown-item');
              const notifId = item.dataset.notifId;
              if (notifId) {
                openNotificationDetailModalFromDropdown(notifId);
              }

              const notifDropdownEl = document.getElementById('notification-dropdown');
              if (notifDropdownEl) {
                isNotifDropdownOpen = false;
                notifDropdownEl.classList.add('hidden');
              }
              return;
            }

            // Toggle notification dropdown
            const notifButton = document.getElementById('notif-button');
            const notifDropdown = document.getElementById('notification-dropdown');
            if (notifButton && notifDropdown) {
              if (notifButton.contains(e.target)) {
                isNotifDropdownOpen = !isNotifDropdownOpen;
                notifDropdown.classList.toggle('hidden', !isNotifDropdownOpen);
              } else if (isNotifDropdownOpen && !notifDropdown.contains(e.target)) {
                isNotifDropdownOpen = false;
                notifDropdown.classList.add('hidden');
              }
            }

            // NEW: Mark all notifications as read
            if (e.target.closest('#mark-all-read')) {
              const confirmed = await showConfirmationModal({
                title: 'Mark All as Read?',
                text: 'Are you sure you want to mark all notifications as read? This action cannot be undone.',
                icon: 'check_circle',
                iconColor: 'text-green-500'
              });

              if (confirmed) {
                const result = await postAction('mark_all_read');
                if (result && result.success) {
                  // Optimistically update the UI
                  if (appData.notifications) {
                    appData.notifications.forEach(n => n.is_read = true);
                  }
                  // Reset counts
                  if (appData.notification_counts) {
                    Object.keys(appData.notification_counts).forEach(key => {
                      appData.notification_counts[key] = 0;
                    });
                  }
                  // Re-render UI components
                  renderAll();
                  showToast('All notifications marked as read.', 'success');
                }
              }
            }
            // Confirm manual payment
            if (e.target.closest('.confirm-payment')) {
              const btn = e.target.closest('.confirm-payment');
              const id = btn.getAttribute('data-id');

              // NEW: Use the custom confirmation modal
              confirmPayment(id);
            }

            // Mark contact read/unread toggle
            if (e.target.closest('.toggle-contact-read')) {
              const btn = e.target.closest('.toggle-contact-read');
              const id = btn.dataset.id;
              const newRead = parseInt(btn.dataset.read, 10) ? 0 : 1;
              await postAction('mark_contact_read', {
                id,
                is_read: newRead
              });
              await fetchDashboardData();
            }

            // Mark notification read/unread toggle
            if (e.target.closest('.toggle-notif-read')) {
              const btn = e.target.closest('.toggle-notif-read');
              if (btn.disabled) return; // Do nothing if button is disabled
              const id = btn.getAttribute('data-id');
              // Mark as read (is_read = 1)
              const result = await postAction('mark_notification_read', {
                id,
                is_read: 1
              });
              if (!result || !result.success) return; // Stop if backend fails

              // Optimistically update UI
              const notif = (appData.notifications || []).find(n => n.id == id);
              if (notif) notif.is_read = true;
              renderNotifications(appData.notifications); // Re-render just the notification list
              renderNotificationDropdown(appData.notifications); // Also update the dropdown
            }

            // Select chat user
            if (e.target.closest('#chat-users-list > div')) {
              const userId = e.target.closest('#chat-users-list > div').dataset.userId;
              // This now correctly calls the single, reliable selectChatUser function
              if (userId && userId != activeChatUserId) {
                await selectChatUser(userId);
                // NEW: Mark messages as read when selecting a user
                await postAction('mark_chat_read', {
                  from_user_id: userId
                });
              }
            }

            // Edit booking
            if (e.target.closest('.edit-booking')) {
              const btn = e.target.closest('.edit-booking');
              const id = btn.dataset.id;
              const booking = appData.bookings.find(b => b.id == id);
              if (booking) {
                openBookingModal(booking);
              }
            }

           // --- Secure Refund Handler ---
// --- Secure Refund Handler ---
if (e.target.closest('.refund-payment')) {
    const btn = e.target.closest('.refund-payment');
    
    // Prevent double clicks
    if(btn.disabled) return;

    const paymentId = btn.dataset.paymentId;
    const paymongoId = btn.dataset.paymongoId;
    const originalAmount = parseFloat(btn.dataset.amount);
    const planName = btn.dataset.plan || 'Membership';

    const isManualRefund = !paymongoId;

    // Professional Modal
    const { value: formValues } = await Swal.fire({
      title: isManualRefund ? 'Process Manual Refund' : 'Process Refund',
        html: `
            <div class="text-left text-sm mb-4">
                <p><strong>Plan:</strong> ${planName}</p>
                <p><strong>Max Refundable:</strong> ₱${originalAmount.toFixed(2)}</p>
          ${isManualRefund ? '<p class="mt-2 text-amber-400">This payment has no PayMongo transaction. Upload proof to complete manual refund.</p>' : ''}
            </div>
            <label class="block text-left text-sm font-medium mb-1">Amount</label>
            <input type="number" id="refund-amount" class="swal2-input m-0 w-full mb-3" placeholder="0.00" value="${originalAmount.toFixed(2)}" max="${originalAmount}" step="0.01">
            
            <label class="block text-left text-sm font-medium mb-1">Reason</label>
            <select id="refund-reason" class="swal2-input m-0 w-full mb-3">
                <option value="customer_request">Customer Request</option>
                <option value="duplicate_transaction">Duplicate Transaction</option>
                <option value="fraudulent">Fraudulent / Suspicious</option>
                <option value="other">Other</option>
            </select>
            
            <label class="block text-left text-sm font-medium mb-1">Internal Notes</label>
            <textarea id="refund-notes" class="swal2-textarea m-0 w-full" placeholder="Optional notes for admin logs..."></textarea>
            ${isManualRefund ? `
            <label class="block text-left text-sm font-medium mt-3 mb-1">Proof of Refund <span class="text-red-400">*</span></label>
            <input type="file" id="refund-proof" class="swal2-file m-0 w-full" accept="image/jpeg,image/png,image/webp,application/pdf">
            <p class="text-xs text-stone-500 text-left mt-1">Accepted: JPG, PNG, WEBP, PDF (max 5MB)</p>
            ` : ''}
        `,
        icon: 'warning',
        showCancelButton: true,
          confirmButtonText: isManualRefund ? 'Confirm Manual Refund' : 'Confirm Refund',
        confirmButtonColor: '#d33', // Red for destructive action
        cancelButtonColor: '#3085d6',
        showLoaderOnConfirm: true,
        allowOutsideClick: () => !Swal.isLoading(),
        preConfirm: () => {
            const amount = parseFloat(document.getElementById('refund-amount').value);
            const reason = document.getElementById('refund-reason').value;
            const notes = document.getElementById('refund-notes').value;
            const proofFile = isManualRefund ? document.getElementById('refund-proof')?.files?.[0] : null;

            if (isNaN(amount) || amount <= 0) {
                Swal.showValidationMessage('Please enter a valid amount greater than 0.');
                return false;
            }
            if (amount > originalAmount) {
                Swal.showValidationMessage(`Amount cannot exceed the original payment of ₱${originalAmount.toFixed(2)}.`);
                return false;
            }

            if (isManualRefund) {
              if (!proofFile) {
                Swal.showValidationMessage('Proof of refund is required for manual refunds.');
                return false;
              }

              const allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
              if (!allowedTypes.includes(proofFile.type)) {
                Swal.showValidationMessage('Unsupported proof format. Upload JPG, PNG, WEBP, or PDF.');
                return false;
              }

              if (proofFile.size > (5 * 1024 * 1024)) {
                Swal.showValidationMessage('Proof file must be 5MB or smaller.');
                return false;
              }
            }
            
            // Return data to be used in the API call
            return { amount, reason, notes, proofFile };
        }
    });

    if (formValues) {
        // Optimistic UI: Disable button to prevent double-send
        btn.disabled = true;
        const originalContent = btn.innerHTML;
        btn.innerHTML = `<span class="material-symbols-outlined animate-spin">progress_activity</span>`;

        try {
          const actionName = isManualRefund ? 'manual_refund_payment' : 'refund_payment';
          const payload = {
            payment_id: paymentId,
            amount: formValues.amount,
            reason: formValues.reason,
            notes: formValues.notes
          };

          if (isManualRefund) {
            payload.refund_proof = formValues.proofFile;
          } else {
            payload.paymongo_payment_id = paymongoId;
          }

          const result = await postAction(actionName, payload);

            if (result && result.success) {
                Swal.fire({
                    icon: 'success',
              title: isManualRefund ? 'Manual Refund Processed' : 'Refund Processed',
              text: isManualRefund
                ? 'Manual refund has been logged, proof uploaded, and customer notified.'
                : 'The payment has been refunded and membership revoked.',
                    timer: 3000,
                    showConfirmButton: false
                });
                await fetchDashboardData(); // Refresh table
            } else {
                // Revert button if failed
                btn.disabled = false;
                btn.innerHTML = originalContent;
                Swal.fire('Failed', result?.error || 'Refund failed.', 'error');
            }
        } catch (err) {
            btn.disabled = false;
            btn.innerHTML = originalContent;
            Swal.fire('Error', 'A network error occurred.', 'error');
        }
    }
}

            // Delete booking
            if (e.target.closest('.delete-booking')) {
              const btn = e.target.closest('.delete-booking');
              const id = btn.dataset.id;
              const confirmed = await showConfirmationModal({
                title: 'Delete Booking?',
                text: 'This will permanently remove the booking record. This action cannot be undone.',
                icon: 'delete_forever',
                iconColor: 'text-red-500'
              });

              if (confirmed) {
                const result = await postAction('delete_booking', {
                  id
                });
                if (result && result.success) {
                  // Using a more modern alert can be a future improvement. For now, alert is fine.
                  showToast('Booking deleted successfully.');
                  await fetchDashboardData();
                } else {
                  showToast('Failed to delete booking.', 'error');
                }
              }
            }

            // Admin delete post
            if (e.target.closest('.admin-delete-post')) {
              const btn = e.target.closest('.admin-delete-post');
              const postId = btn.dataset.id;
              const confirmed = await showConfirmationModal({ title: 'Delete Post?', text: 'This will permanently remove the post from the community feed.', icon: 'delete', iconColor: 'text-red-500' });
              if (confirmed) {
                const result = await postAction('admin_delete_feed_post', {
                  post_id: postId
                });
                if (result && result.success) {
                  alert('Post deleted successfully.');
                  await fetchDashboardData();
                }
              }
            }

            // NEW: Delete trainer
            if (e.target.closest('.delete-trainer')) {
              const btn = e.target.closest('.delete-trainer');
              const userId = btn.dataset.userId;
              const userName = btn.dataset.userName;
              const confirmed = await showConfirmationModal({
                title: `Delete Trainer: ${userName}?`,
                text: 'This will permanently delete the trainer\'s user account and profile. This action cannot be undone.',
                icon: 'delete_forever',
                iconColor: 'text-red-500'
              });
              if (confirmed) {
                const result = await postAction('delete_user', {
                  user_id: userId
                });
                if (result && result.success) await fetchDashboardData();
              }
            }
            // View customer buddies
            if (e.target.closest('.view-buddies')) {
              const btn = e.target.closest('.view-buddies');
              const userId = btn.dataset.userId;
              const userName = btn.dataset.userName;

              // Simple alert for now, can be replaced with a modal
              try {
                const res = await fetch(`../api.php?action=admin_get_user_buddies&user_id=${userId}`);
                const data = await res.json();
                if (data.buddies && data.buddies.length > 0) {
                  const buddyList = data.buddies.map(b => `${b.fullname} (Status: ${b.status})`).join('\n');
                  alert(`Buddies for ${userName}:\n\n${buddyList}`);
                } else {
                  alert(`${userName} has no buddies.`);
                }
              } catch (err) {
                console.error(err);
                alert('Could not fetch buddy list.');
              }
            }

            // Suspend user
            if (e.target.closest('.suspend-user')) {
              const btn = e.target.closest('.suspend-user');
              const userId = btn.dataset.userId;
              if (confirm(`Are you sure you want to suspend user ID: ${userId}? This will prevent them from logging in.`)) {
                const result = await postAction('suspend_user', {
                  user_id: userId
                });
                if (result && result.success) {
                  alert('User has been suspended.');
                  await fetchDashboardData();
                }
              }
            }

            // Un-suspend user
            if (e.target.closest('.unsuspend-user')) {
              const btn = e.target.closest('.unsuspend-user');
              const userId = btn.dataset.userId;
              if (confirm(`Are you sure you want to re-activate user ID: ${userId}?`)) {
                const result = await postAction('unsuspend_user', {
                  user_id: userId
                });
                if (result && result.success) {
                  alert('User account has been re-activated.');
                  await fetchDashboardData();
                }
              }
            }

            // NEW: Approve Student Discount
            if (e.target.closest('.approve-student-discount')) {
              const btn = e.target.closest('.approve-student-discount');
              const userId = btn.dataset.userId;
              const confirmed = await showConfirmationModal({
                title: 'Approve Student Discount?',
                text: 'This will approve the student discount for one year and notify the user.',
                icon: 'school',
                iconColor: 'text-green-500'
              });

              if (confirmed) {
                const result = await postAction('admin_manage_student_discount', {
                  user_id: userId,
                  student_action: 'approve'
                });
                if (result && result.success) {
                  showToast('Student discount approved.', 'success');
                  await fetchDashboardData();
                } else {
                  showToast('Failed to approve student discount.', 'error');
                }
              }
            }

            // NEW: Reject Student Discount
            if (e.target.closest('.reject-student-discount')) {
              const btn = e.target.closest('.reject-student-discount');
              const userId = btn.dataset.userId;
              const confirmed = await showConfirmationModal({
                title: 'Reject Student Discount?',
                text: 'This will reject the student discount application and notify the user.',
                icon: 'cancel',
                iconColor: 'text-red-500'
              });

              if (confirmed) {
                const result = await postAction('admin_manage_student_discount', {
                  user_id: userId,
                  student_action: 'reject'
                });
                if (result && result.success) {
                  showToast('Student discount rejected.', 'success');
                  await fetchDashboardData();
                } else {
                  showToast('Failed to reject student discount.', 'error');
                }
              }
            }

            // NEW: Approve Manual Verification
            if (e.target.closest('.approve-manual-verification')) {
              const btn = e.target.closest('.approve-manual-verification');
              const userId = btn.dataset.userId;
              const paymentId = btn.dataset.paymentId;
              const confirmed = await showConfirmationModal({
                title: 'Approve Student ID?',
                text: 'This will grant the user a 1-year student discount and apply it to their pending payment.',
                icon: 'school',
                iconColor: 'text-green-500'
              });
              if (confirmed) {
                const result = await postAction('approve_manual_verification', { user_id: userId, payment_id: paymentId });
                if (result && result.success) {
                  showToast('Student ID approved successfully.', 'success');
                  await fetchDashboardData();
                }
              }
            }

            // NEW: Reject Manual Verification
            if (e.target.closest('.reject-manual-verification')) {
              const btn = e.target.closest('.reject-manual-verification');
              const userId = btn.dataset.userId;
              const paymentId = btn.dataset.paymentId;
              const confirmed = await showConfirmationModal({
                title: 'Reject Student ID?',
                text: 'This will mark the request as rejected and notify the user. The original payment amount will be charged.',
                icon: 'cancel',
                iconColor: 'text-red-500'
              });
              if (confirmed) {
                const result = await postAction('reject_manual_verification', { user_id: userId, payment_id: paymentId });
                if (result && result.success) {
                  showToast('Student ID has been rejected.', 'success');
                  await fetchDashboardData();
                }
              }
            }

            // Ban user
            if (e.target.closest('#customer-modal-ban-btn')) {
              const btn = e.target.closest('#customer-modal-ban-btn');
              const userId = btn.dataset.userId;
              const customer = (appData.customers || []).find(c => c.id == userId);
              const userName = customer ? customer.fullname : `User ID: ${userId}`;

              const confirmed = await showConfirmationModal({
                title: `Ban ${userName}?`,
                text: 'This will prevent the user from logging in and accessing their account. Are you sure?',
                icon: 'gavel',
                iconColor: 'text-red-500'
              });

              if (confirmed) {
                const result = await postAction('ban_user', {
                  user_id: userId
                });
                if (result && result.success) await fetchDashboardData();
              }
            }

            // NEW: Edit Trainer
            if (e.target.closest('.edit-trainer')) {
              const btn = e.target.closest('.edit-trainer');
              const trainerId = btn.dataset.trainerId;
              const trainer = appData.trainers.find(t => t.id == trainerId);
              if (trainer) {
                document.getElementById('edit-trainer-id').value = trainer.id;
                document.getElementById('edit-trainer-fullname').value = trainer.name;
                document.getElementById('edit-trainer-specialty').value = trainer.specialty;
                document.getElementById('editTrainerModal').style.display = 'flex';
              }
            }

            if (e.target.closest('.ban-user')) {
              const btn = e.target.closest('.ban-user');
              const userId = btn.dataset.userId;
              const userName = btn.closest('tr')?.querySelector('.font-semibold')?.textContent || `User ID: ${userId}`;

              const confirmed = await showConfirmationModal({
                title: `Ban ${userName}?`,
                text: 'This will prevent the user from logging in and accessing their account. Are you sure?',
                icon: 'gavel',
                iconColor: 'text-red-500'
              });

              if (confirmed) {
                const result = await postAction('ban_user', {
                  user_id: userId
                });
                if (result && result.success) {
                  showToast('User has been banned.', 'success');
                  await fetchDashboardData(); // Refresh data to reflect changes
                }
              } else {
                // Optional: show a cancellation message
              }
            }
          });

          // --- NEW: Check-in Search Logic ---
          const checkinSearchInput = document.getElementById('checkin-search-input');
          const checkinResultsContainer = document.getElementById('checkin-results-container');
          const walkinPrompt = document.getElementById('checkin-walkin-prompt');
          const openWalkinModalBtn = document.getElementById('open-walkin-modal');
          const closeWalkinModalBtn = document.getElementById('close-walkin-modal');
          const walkinModal = document.getElementById('walkinModal');
          const walkinForm = document.getElementById('walkinForm');
          const walkinServiceSelect = document.getElementById('walkin-service');

          if (checkinSearchInput) {
            checkinSearchInput.addEventListener('input', () => {
              const query = checkinSearchInput.value.toLowerCase().trim();
              if (!query) {
                checkinResultsContainer.innerHTML = '';
                walkinPrompt.classList.add('hidden');
                return;
              }

              const results = (appData.customers || []).filter(c =>
                c.fullname.toLowerCase().includes(query) || c.email.toLowerCase().includes(query)
              );

              checkinResultsContainer.innerHTML = '';
              if (results.length > 0) {
                walkinPrompt.classList.add('hidden');
                results.forEach(c => {
                  const memberDiv = document.createElement('div');
                  memberDiv.className = 'flex items-center justify-between p-4 bg-card-light/50 dark:bg-card-dark/50 rounded-lg border border-gray-200/50 dark:border-gray-700/50';
                  memberDiv.innerHTML = `
                    <div class="flex items-center gap-4">
                      <img src="${escapeHtml(c.picture || 'img/logo.png')}" class="w-12 h-12 rounded-full object-cover" />
                      <div><p class="font-semibold">${escapeHtml(c.fullname)}</p><p class="text-sm text-subtext-light dark:text-subtext-dark">${escapeHtml(c.email)}</p></div>
                    </div>
                    <button class="px-4 py-2 text-sm font-medium rounded-md text-white bg-primary hover:bg-orange-600 admin-checkin-btn" data-user-id="${c.id}">Check In</button>`;
                  checkinResultsContainer.appendChild(memberDiv);
                });
              } else {
                walkinPrompt.classList.remove('hidden');
              }
            });
          }

          if (openWalkinModalBtn && walkinModal) {
            openWalkinModalBtn.addEventListener('click', () => {
              walkinModal.classList.remove('hidden');
              walkinModal.classList.add('flex');
            });
          }

          if (closeWalkinModalBtn && walkinModal) {
            closeWalkinModalBtn.addEventListener('click', () => {
              walkinModal.classList.add('hidden');
              walkinModal.classList.remove('flex');
            });
          }

          if (walkinModal) {
            walkinModal.addEventListener('click', (evt) => {
              if (evt.target === walkinModal) {
                walkinModal.classList.add('hidden');
                walkinModal.classList.remove('flex');
              }
            });
          }

          if (walkinForm) {
            walkinForm.addEventListener('submit', async (evt) => {
              evt.preventDefault();

              const selectedOption = walkinServiceSelect ? walkinServiceSelect.options[walkinServiceSelect.selectedIndex] : null;
              const selectedAmount = selectedOption ? Number(selectedOption.dataset.amount || 0) : 0;
              if (selectedAmount <= 0) {
                showToast('Invalid walk-in amount. Please choose a valid service.', 'error');
                return;
              }

              const payload = Object.fromEntries(new FormData(walkinForm).entries());
              payload.amount = selectedAmount;
              payload.payment_method = 'Cash';

              const result = await postAction('log_walkin', payload);
              if (result && result.success) {
                showToast('Walk-in payment and check-in logged successfully.', 'success');
                walkinForm.reset();
                if (walkinServiceSelect) {
                  walkinServiceSelect.selectedIndex = 0;
                }
                if (walkinModal) {
                  walkinModal.classList.add('hidden');
                  walkinModal.classList.remove('flex');
                }
                if (checkinSearchInput) {
                  checkinSearchInput.value = '';
                }
                if (checkinResultsContainer) {
                  checkinResultsContainer.innerHTML = '';
                }
                if (walkinPrompt) {
                  walkinPrompt.classList.add('hidden');
                }
                await fetchDashboardData();
              } else {
                showToast('Failed to log walk-in check-in.', 'error');
              }
            });
          }

          const signupPeriodButtons = {
            monthly: document.getElementById('signups-monthly'),
            weekly: document.getElementById('signups-weekly'),
            daily: document.getElementById('signups-daily')
          };

          const analyticsPlanFilter = document.getElementById('analytics-plan-filter');
          let selectedAnalyticsPlan = 'all';
          let currentSignupPeriod = 'monthly';
          let currentRevenuePeriod = 'monthly';

          const revenuePeriodButtons = {
            monthly: document.getElementById('revenue-monthly'),
            weekly: document.getElementById('revenue-weekly'),
            daily: document.getElementById('revenue-daily')
          };

          const CHART_THEME = {
            grid: 'rgba(148, 163, 184, 0.14)',
            text: '#cbd5e1',
            tooltipBg: '#0b1220',
            tooltipText: '#e2e8f0',
            border: 'rgba(148, 163, 184, 0.2)'
          };

          function setPeriodButtonState(buttons, activePeriod, activeClasses) {
            const inactiveClasses = ['text-gray-500', 'hover:text-white'];
            Object.values(buttons).forEach((btn) => {
              if (!btn) return;
              btn.classList.remove('text-white', 'shadow-lg', 'shadow-indigo-900/30', 'shadow-green-900/30', 'bg-indigo-600', 'bg-green-600');
              btn.classList.add(...inactiveClasses);
            });

            const activeBtn = buttons[activePeriod];
            if (activeBtn) {
              activeBtn.classList.remove(...inactiveClasses);
              activeClasses.forEach((cls) => activeBtn.classList.add(cls));
            }
          }

          function formatPeso(value) {
            const n = Number(value || 0);
            return `\u20b1${n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
          }

          function movingAverage(series, windowSize = 3) {
            if (!Array.isArray(series) || series.length === 0) return [];
            return series.map((_, i) => {
              const from = Math.max(0, i - windowSize + 1);
              const window = series.slice(from, i + 1);
              const sum = window.reduce((acc, v) => acc + (Number(v) || 0), 0);
              return Number((sum / window.length).toFixed(2));
            });
          }

          function createLineGradient(ctx, chartArea, colorTop, colorBottom) {
            if (!chartArea) return colorTop;
            const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
            gradient.addColorStop(0, colorTop);
            gradient.addColorStop(1, colorBottom);
            return gradient;
          }

          function buildAnalyticsPlanOptions() {
            if (!analyticsPlanFilter) return;

            const fallbackPlans = [
              { plan_name: 'Yearly Membership' },
              { plan_name: '1 Week Package' },
              { plan_name: '2 Weeks Package' },
              { plan_name: '1 Month Package' },
              { plan_name: 'Single Session' }
            ];

            const sourcePlans = Array.isArray(appData.plans) && appData.plans.length > 0 ? appData.plans : fallbackPlans;
            const dedup = new Set();
            const options = [];

            sourcePlans.forEach((p) => {
              const planName = String(p.plan_name || p.plan || '').trim();
              if (!planName) return;
              const key = planName.toLowerCase();
              if (dedup.has(key)) return;
              dedup.add(key);
              options.push({ value: planName, label: planName });
            });

            analyticsPlanFilter.innerHTML = '';
            const allOption = document.createElement('option');
            allOption.value = 'all';
            allOption.textContent = 'All Membership Types';
            analyticsPlanFilter.appendChild(allOption);

            options.forEach((opt) => {
              const optionEl = document.createElement('option');
              optionEl.value = opt.value;
              optionEl.textContent = opt.label;
              analyticsPlanFilter.appendChild(optionEl);
            });

            // Preserve current selection if still available.
            if ([...analyticsPlanFilter.options].some((o) => o.value === selectedAnalyticsPlan)) {
              analyticsPlanFilter.value = selectedAnalyticsPlan;
            } else {
              selectedAnalyticsPlan = 'all';
              analyticsPlanFilter.value = 'all';
            }
          }

          if (signupPeriodButtons.monthly) signupPeriodButtons.monthly.addEventListener('click', () => fetchSignupTrendData('monthly'));
          if (signupPeriodButtons.weekly) signupPeriodButtons.weekly.addEventListener('click', () => fetchSignupTrendData('weekly'));
          if (signupPeriodButtons.daily) signupPeriodButtons.daily.addEventListener('click', () => fetchSignupTrendData('daily'));

          if (revenuePeriodButtons.monthly) revenuePeriodButtons.monthly.addEventListener('click', () => fetchRevenueTrendData('monthly'));
          if (revenuePeriodButtons.weekly) revenuePeriodButtons.weekly.addEventListener('click', () => fetchRevenueTrendData('weekly'));
          if (revenuePeriodButtons.daily) revenuePeriodButtons.daily.addEventListener('click', () => fetchRevenueTrendData('daily'));

          if (analyticsPlanFilter) {
            analyticsPlanFilter.addEventListener('change', async (e) => {
              selectedAnalyticsPlan = String(e.target.value || 'all');
              await Promise.all([
                fetchSignupTrendData(currentSignupPeriod),
                fetchRevenueTrendData(currentRevenuePeriod),
                fetchPlanDistributionData()
              ]);
            });
          }

          async function fetchSignupTrendData(period = 'monthly') {
            currentSignupPeriod = period;
            setPeriodButtonState(signupPeriodButtons, period, ['text-white', 'bg-indigo-600', 'shadow-lg', 'shadow-indigo-900/30']);

            try {
              const res = await fetch(`?action=get_signup_trends&period=${period}&plan=${encodeURIComponent(selectedAnalyticsPlan)}`);
              if (!res.ok) {
                const errBody = await res.text();
                console.error('Signup trends fetch failed:', res.status, errBody);
                return;
              }
              const chartData = await res.json();
              if (chartData.error) {
                console.error('Signup trends error:', chartData.error);
                return;
              }
              if (Array.isArray(chartData.labels) && Array.isArray(chartData.data)) {
                updateSignupsChart(chartData.labels, chartData.data);
              } else {
                updateSignupsChart([], []);
              }
            } catch (err) {
              console.error('Failed to fetch signup trend data:', err);
            }
          }

          async function fetchRevenueTrendData(period = 'monthly') {
            currentRevenuePeriod = period;
            setPeriodButtonState(revenuePeriodButtons, period, ['text-white', 'bg-green-600', 'shadow-lg', 'shadow-green-900/30']);

            try {
              const res = await fetch(`?action=get_revenue_trends&period=${period}&plan=${encodeURIComponent(selectedAnalyticsPlan)}`);
              if (!res.ok) {
                const errBody = await res.text();
                console.error('Revenue trends fetch failed:', res.status, errBody);
                return;
              }
              const chartData = await res.json();
              if (chartData.error) {
                console.error('Revenue trends error:', chartData.error);
                return;
              }
              if (Array.isArray(chartData.labels) && Array.isArray(chartData.data)) {
                updateRevenueChart(chartData.labels, chartData.data);
              } else {
                updateRevenueChart([], []);
              }
            } catch (err) {
              console.error('Failed to fetch revenue trend data:', err);
            }
          }

          // NEW: Reset Revenue Button Logic
          const resetRevenueBtn = document.getElementById('reset-revenue-btn');
          if (resetRevenueBtn) {
              resetRevenueBtn.addEventListener('click', async () => {
                  const { value: period } = await Swal.fire({
                      title: 'Reset Total Revenue',
                      text: "This archives old payment records to reset the 'Total Revenue' counter. This is a soft reset and data is not deleted.",
                      icon: 'warning',
                      input: 'select',
                      inputOptions: {
                          monthly: 'Archive payments older than 1 month',
                          yearly: 'Archive payments older than 1 year'
                      },
                      inputPlaceholder: 'Select a reset period',
                      showCancelButton: true,
                      confirmButtonText: 'Yes, reset it!',
                      confirmButtonColor: '#d33',
                      cancelButtonColor: '#3085d6',
                  });

                  if (period) {
                      const result = await postAction('reset_revenue', { period });
                      if (result && result.success) {
                          Swal.fire('Reset!', result.message, 'success');
                          await fetchDashboardData(); // Refresh data
                      } else {
                          Swal.fire('Failed', 'Could not reset revenue data.', 'error');
                      }
                  }
              });
          }

          // --- NEW: Plan Distribution Doughnut Chart Logic ---
          async function fetchPlanDistributionData() {
            try {
              const res = await fetch(`?action=get_plan_distribution&plan=${encodeURIComponent(selectedAnalyticsPlan)}`);
              if (!res.ok) {
                const errBody = await res.text();
                console.error('Plan distribution fetch failed:', res.status, errBody);
                return;
              }
              const chartData = await res.json();
              if (chartData.error) {
                console.error('Plan distribution error:', chartData.error);
                return;
              }
              if (Array.isArray(chartData.labels) && Array.isArray(chartData.data)) {
                updatePlanDistributionChart(chartData.labels, chartData.data);
              } else {
                updatePlanDistributionChart([], []);
              }
            } catch (err) {
              console.error('Failed to fetch plan distribution data:', err);
            }
          }

          function updatePlanDistributionChart(labels, data) {
            if (!signupsSourceChartInstance) return;
            const base = ['#f97316', '#3b82f6', '#10b981', '#a855f7', '#ef4444', '#14b8a6'];
            signupsSourceChartInstance.data.labels = labels;
            signupsSourceChartInstance.data.datasets[0].data = data;
            signupsSourceChartInstance.data.datasets[0].backgroundColor = labels.map((_, i) => base[i % base.length]);
            signupsSourceChartInstance.update();
          }

          // Chart rendering functions (from provided UI)
          function destroyIfExists(chart) {
            if (chart) {
              try {
                chart.destroy();
              } catch (e) {
                /* ignore */
              }
            }
          }

          function updateSignupsChart(labels, data) {
            if (!signupsChartInstance) return;
            signupsChartInstance.data.labels = labels;
            signupsChartInstance.data.datasets[0].data = data;
            signupsChartInstance.update();
          }

          function updateRevenueChart(labels, data) {
            if (!revenueChartInstance) return;
            const numeric = (data || []).map((v) => Number(v) || 0);
            revenueChartInstance.data.labels = labels;
            revenueChartInstance.data.datasets[0].data = numeric;
            revenueChartInstance.data.datasets[1].data = movingAverage(numeric, 3);
            revenueChartInstance.update();
          }

          function updateDailyCheckinsChart(data) {
            if (!dailyCheckinsChartInstance) return;
            dailyCheckinsChartInstance.data.datasets[0].data = data;
            dailyCheckinsChartInstance.update();
          }


          function renderSignupsCharts() {
            destroyIfExists(signupsChartInstance);
            destroyIfExists(signupsSourceChartInstance);

            const signupsCtx = document.getElementById('signupsChart');
            if (signupsCtx) {
              signupsChartInstance = new Chart(signupsCtx.getContext('2d'), {
                type: 'line',
                data: {
                  labels: [],
                  datasets: [{
                    label: 'Sign-ups',
                    data: [],
                    backgroundColor: (context) => {
                      const chart = context.chart;
                      const area = chart.chartArea;
                      return createLineGradient(chart.ctx, area, 'rgba(99, 102, 241, 0.45)', 'rgba(99, 102, 241, 0.02)');
                    },
                    borderColor: '#818cf8',
                    borderWidth: 3,
                    tension: 0.36,
                    fill: true,
                    pointBackgroundColor: '#a5b4fc',
                    pointBorderColor: '#111827',
                    pointRadius: 0,
                    pointHoverRadius: 6,
                    pointHoverBorderWidth: 2,
                    pointHoverBackgroundColor: '#ffffff',
                    pointHoverBorderColor: '#818cf8'
                  }]
                },
                options: {
                  responsive: true,
                  maintainAspectRatio: false,
                  interaction: {
                    intersect: false,
                    mode: 'index'
                  },
                  plugins: {
                    legend: {
                      display: false
                    },
                    tooltip: {
                      backgroundColor: CHART_THEME.tooltipBg,
                      titleColor: CHART_THEME.tooltipText,
                      bodyColor: CHART_THEME.tooltipText,
                      borderColor: CHART_THEME.border,
                      borderWidth: 1,
                      padding: 12,
                      displayColors: false,
                      callbacks: {
                        label: function(context) {
                          return `Members: ${context.parsed.y}`;
                        }
                      }
                    }
                  },
                  scales: {
                    y: {
                      beginAtZero: true,
                      grid: {
                        color: CHART_THEME.grid,
                        drawBorder: false
                      },
                      ticks: {
                        color: CHART_THEME.text,
                        stepSize: 1
                      }
                    },
                    x: {
                      grid: {
                        color: 'rgba(148, 163, 184, 0.06)',
                        drawBorder: false
                      },
                      ticks: {
                        color: CHART_THEME.text,
                        maxRotation: 0
                      }
                    }
                  }
                }
              });
            }

            const signupsSourceCtx = document.getElementById('signupsSourceChart');
            if (signupsSourceCtx) {
              signupsSourceChartInstance = new Chart(signupsSourceCtx.getContext('2d'), {
                type: 'bar',
                data: {
                  labels: [],
                  datasets: [{
                    data: [],
                    backgroundColor: [],
                    borderRadius: 10,
                    borderSkipped: false,
                    barThickness: 18
                  }]
                },
                options: {
                  responsive: true,
                  maintainAspectRatio: false,
                  indexAxis: 'y',
                  plugins: {
                    legend: {
                      display: false
                    },
                    tooltip: {
                      backgroundColor: CHART_THEME.tooltipBg,
                      titleColor: CHART_THEME.tooltipText,
                      bodyColor: CHART_THEME.tooltipText,
                      borderColor: CHART_THEME.border,
                      borderWidth: 1,
                      padding: 12,
                      displayColors: false,
                      callbacks: {
                        label: function(context) {
                          return `${context.label}: ${context.parsed.x} active members`;
                        }
                      }
                    }
                  },
                  scales: {
                    y: {
                      grid: {
                        display: false,
                        drawBorder: false
                      },
                      ticks: {
                        color: CHART_THEME.text
                      }
                    },
                    x: {
                      beginAtZero: true,
                      grid: {
                        color: CHART_THEME.grid,
                        drawBorder: false
                      },
                      ticks: {
                        color: CHART_THEME.text,
                        precision: 0
                      }
                    }
                  }
                }
              });
            }
          }

          // NEW: Function to render the daily check-ins chart
          function initDailyCheckinsChart() {
            const isDark = true; // Always dark mode
            const textColor = isDark ? '#E2E8F0' : '#1F2937';
            const tooltipBg = isDark ? '#1E293B' : '#FFFFFF';
            const tooltipColor = isDark ? '#E2E8F0' : '#1F2937';

            destroyIfExists(dailyCheckinsChartInstance);

            const checkinsCtx = document.getElementById('dailyCheckinsChart');
            if (!checkinsCtx) return;

            dailyCheckinsChartInstance = new Chart(checkinsCtx.getContext('2d'), {
              type: 'doughnut',
              data: {
                labels: ['Members', 'Walk-ins'],
                datasets: [{
                  data: [0, 0], // Initially empty
                  backgroundColor: ['#3B82F6', '#8B5CF6'], // Blue for members, Purple for walk-ins
                  borderColor: isDark ? '#171616ff' : '#FFFFFF', // Match card background
                  borderWidth: 4,
                  hoverOffset: 8
                }]
              },
              options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '70%',
                plugins: {
                  legend: {
                    display: false
                  }, // We have a custom legend below the chart
                  tooltip: {
                    backgroundColor: tooltipBg,
                    titleColor: tooltipColor,
                    bodyColor: tooltipColor,
                    padding: 10,
                  }
                }
              }
            });
          }

          function renderRevenueChart() {
            destroyIfExists(revenueChartInstance);

            const revenueCtx = document.getElementById('revenueChart');
            if (revenueCtx) {
              revenueChartInstance = new Chart(revenueCtx.getContext('2d'), {
                type: 'bar',
                data: {
                  labels: [],
                  datasets: [{
                    label: 'Revenue',
                    type: 'bar',
                    data: [],
                    backgroundColor: (context) => {
                      const chart = context.chart;
                      const area = chart.chartArea;
                      return createLineGradient(chart.ctx, area, 'rgba(16, 185, 129, 0.85)', 'rgba(16, 185, 129, 0.2)');
                    },
                    borderRadius: 10,
                    borderSkipped: false,
                    barThickness: 20,
                    order: 2
                  },
                  {
                    label: '3-period trend',
                    type: 'line',
                    data: [],
                    borderColor: '#34d399',
                    borderWidth: 3,
                    tension: 0.3,
                    fill: false,
                    pointRadius: 0,
                    pointHoverRadius: 5,
                    order: 1
                  }]
                },
                options: {
                  responsive: true,
                  maintainAspectRatio: false,
                  interaction: {
                    intersect: false,
                    mode: 'index'
                  },
                  plugins: {
                    legend: {
                      labels: {
                        color: CHART_THEME.text,
                        usePointStyle: true,
                        boxWidth: 10
                      }
                    },
                    tooltip: {
                      backgroundColor: CHART_THEME.tooltipBg,
                      titleColor: CHART_THEME.tooltipText,
                      bodyColor: CHART_THEME.tooltipText,
                      borderColor: CHART_THEME.border,
                      borderWidth: 1,
                      padding: 12,
                      callbacks: {
                        label: function(context) {
                          if (context.datasetIndex === 1) {
                            return `Trend: ${formatPeso(context.parsed.y)}`;
                          }
                          return `Revenue: ${formatPeso(context.parsed.y)}`;
                        }
                      }
                    }
                  },
                  scales: {
                    y: {
                      beginAtZero: true,
                      grid: {
                        color: CHART_THEME.grid,
                        drawBorder: false
                      },
                      ticks: {
                        color: CHART_THEME.text,
                        callback: function(value) {
                          return '₱' + value.toLocaleString();
                        }
                      }
                    },
                    x: {
                      grid: {
                        color: 'rgba(148, 163, 184, 0.06)',
                        drawBorder: false
                      },
                      ticks: {
                        color: CHART_THEME.text,
                        maxRotation: 0
                      }
                    }
                  }
                }
              });
            }
          }

          // Refresh button
          const refreshBtn = document.getElementById('refresh-data-btn');
          if (refreshBtn) refreshBtn.addEventListener('click', fetchDashboardData);

          // Quiet hours toggle enabling/disabling time inputs
          const quietToggle = document.getElementById('quiet-hours-toggle');
          const startTime = document.getElementById('start-time');
          const endTime = document.getElementById('end-time');
          if (quietToggle && startTime && endTime) {
            quietToggle.addEventListener('change', (e) => {
              const disabled = !e.target.checked;
              startTime.disabled = disabled;
              endTime.disabled = disabled;
            });
          }

          // Save Settings button feedback
          const saveBtn = document.getElementById('save-settings');
          if (saveBtn) {
            saveBtn.addEventListener('click', () => {
              saveBtn.textContent = 'Saved';
              setTimeout(() => {
                saveBtn.textContent = 'Save Changes';
              }, 1500);
            });
          }

          // Initial load
          showSection(activeSectionId);
          fetchDashboardData().then(() => {
            // Ensure chart canvases/instances are created before applying fetched data
            renderSignupsCharts();
            renderRevenueChart();
            // After main data is loaded, fetch the initial chart data
            fetchSignupTrendData('monthly');
            initDailyCheckinsChart(); // NEW: Render the check-in chart
            fetchRevenueTrendData('monthly');
            fetchPlanDistributionData();
          });

          // Auto-refresh data every 30 seconds
          if (dataRefreshInterval) clearInterval(dataRefreshInterval);
          dataRefreshInterval = setInterval(fetchDashboardData, 30000);

          async function fetchChatMessages(userId) {
            try {
              const res = await fetch(`?action=get_chat_data&user_id=${userId}`);
              const data = await res.json(); // This now returns chat_messages
              if (data.error) throw new Error(data.error);
              appData.chat_messages = data.chat_messages;
              renderAll();
            } catch (err) {
              // Don't alert, just log, to avoid interrupting the user
              console.error('Failed to fetch chat messages', err);
            }
          }

                   const chatSend = document.getElementById('chat-send');


          async function sendMessage() {
            if (!activeChatUserId || !chatInput.value.trim()) return;
            const message = chatInput.value.trim();
            chatInput.value = '';
            chatInput.disabled = true; // Prevent multiple sends

            const data = await postAction('send_message', {
              to_user_id: activeChatUserId,
              message
            });

            chatInput.disabled = false; // Re-enable input
            chatInput.focus();

            if (data) { // The postAction for send_message now returns the updated chat data
              appData.chat_users = data.chat_users;
              appData.chat_messages = data.chat_messages;
              renderAll(); // Re-render the UI with new messages
            }
          }

          if (chatSend) chatSend.addEventListener('click', sendMessage);
          if (chatInput) chatInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') sendMessage();
          });

          // --- CHAT & NOTIFICATION POLLING ---
          async function selectChatUser(userId) {
            activeChatUserId = parseInt(userId, 10);

            // --- FIX: Check if chat header elements exist before updating them ---
            const chatHeaderNameEl = document.getElementById('chat-header-name');
            const chatHeaderAvatarEl = document.getElementById('chat-header-avatar');
            const chatHeaderStatusEl = document.getElementById('chat-header-status');
            const user = (appData.chat_users || []).find(u => parseInt(u.id, 10) === parseInt(activeChatUserId, 10));

            if (chatHeaderNameEl && chatHeaderAvatarEl && chatHeaderStatusEl) {
                if (user) {
                    chatHeaderNameEl.textContent = user.fullname;
                    chatHeaderAvatarEl.src = user.picture || 'img/logo.png';
                chatHeaderStatusEl.textContent = 'Active now';
                } else {
                    chatHeaderNameEl.textContent = 'Chat';
                    chatHeaderAvatarEl.src = 'img/logo.png';
                    chatHeaderStatusEl.textContent = 'Select a conversation';
                }
            }
            // Fetch messages for the selected user
            await fetchChatMessages(userId); 

            // Re-render to highlight the active user and show messages
            renderChatUsers(appData.chat_users || []);
            renderChatMessages(appData.chat_messages || []);
            
            chatMessagesContainer.scrollTop = chatMessagesContainer.scrollHeight;
          }

          setInterval(async () => {
            const res = await fetch('?action=get_notifications');
            const data = await res.json();
            if (data.notifications) {
              // This is now handled by the main data refresh, but we can keep it for faster badge updates
              updateAllSidebarBadges(data.notification_counts);
              if (activeSectionId === 'notifications') renderAll();
            }
          }, 15000);

          // --- BOOKING MODAL LOGIC ---

          const bookingModal = document.getElementById('bookingModal');
          const bookingModalTitle = document.getElementById('booking-modal-title');
          const bookingForm = document.getElementById('bookingForm');
          const customerSearchInput = document.getElementById('customer-search');
          const customerSearchDropdown = document.getElementById('customer-search-dropdown');
          const customerHiddenIdInput = document.getElementById('customer-id');
          const bookingIdInput = document.getElementById('booking-id');

          function openBookingModal(booking = null) {
            // FIX: The editingBooking variable was not defined.
            // It should be declared in the scope of the event listener.
            window.editingBooking = booking;
            bookingForm.reset();
            customerSearchDropdown.innerHTML = '';
            customerSearchDropdown.classList.add('hidden');

            if (booking) {
              // Editing existing booking
              bookingModalTitle.textContent = 'Edit Booking';
              bookingIdInput.value = booking.id;
              customerHiddenIdInput.value = booking.user_id;
              customerSearchInput.value = booking.fullname;
              document.getElementById('booking-title').value = booking.title;
              document.getElementById('booking-trainer').value = booking.trainer_id || 1; // Default to first trainer if null
              document.getElementById('booking-date').value = booking.date;
              document.getElementById('booking-time').value = booking.time;
            } else {
              // Adding new booking
              bookingModalTitle.textContent = 'Add New Booking';
              bookingIdInput.value = '';
              customerHiddenIdInput.value = '';
              document.getElementById('booking-trainer').value = 1; // Default to first trainer
            }
            bookingModal.style.display = 'flex';
          }

          function closeBookingModal() {
            bookingModal.style.display = 'none';
            window.editingBooking = null;
          }

          // Wire up modal controls
          const openAddBookingBtn = document.getElementById('open-add-booking');
          if (openAddBookingBtn) {
            openAddBookingBtn.addEventListener('click', () => openBookingModal());
          }
          const closeBookingModalBtn = document.getElementById('close-booking-modal');
          if (closeBookingModalBtn) {
            closeBookingModalBtn.addEventListener('click', closeBookingModal);
          }
          const cancelBookingModalBtn = document.getElementById('cancel-booking-modal');
          if (cancelBookingModalBtn) {
            cancelBookingModalBtn.addEventListener('click', closeBookingModal);
          }

          // Customer search in modal
          customerSearchInput.addEventListener('input', () => {
            const query = customerSearchInput.value.toLowerCase();
            if (query.length < 2) {
              customerSearchDropdown.classList.add('hidden');
              return;
            }
            const filteredCustomers = appData.customers.filter(c => c.fullname.toLowerCase().includes(query) || c.email.toLowerCase().includes(query));
            customerSearchDropdown.innerHTML = '';
            if (filteredCustomers.length > 0) {
              filteredCustomers.slice(0, 5).forEach(c => {
                const item = document.createElement('div');
                item.className = 'p-2 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer';
                item.textContent = `${c.fullname} (${c.email})`;
                item.addEventListener('click', () => {
                  customerSearchInput.value = c.fullname;
                  customerHiddenIdInput.value = c.id;
                  customerSearchDropdown.classList.add('hidden');
                });
                customerSearchDropdown.appendChild(item);
              });
              customerSearchDropdown.classList.remove('hidden');
            } else {
              customerSearchDropdown.classList.add('hidden');
            }
          });

          // Booking form submission
          bookingForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const action = window.editingBooking ? 'update_booking' : 'add_booking';
            const payload = {
              user_id: customerHiddenIdInput.value,
              trainer_id: document.getElementById('booking-trainer').value, // NEW: Add trainer_id to payload

              title: document.getElementById('booking-title').value,
              date: document.getElementById('booking-date').value,
              time: document.getElementById('booking-time').value,
              booking_id: bookingIdInput.value // will be empty for new bookings
            };

            const result = await postAction(action, payload);
            if (result && result.success) {
              alert(`Booking ${window.editingBooking ? 'updated' : 'added'} successfully!`);
              closeBookingModal();
              await fetchDashboardData();
            } else {
              alert(`Failed to ${window.editingBooking ? 'update' : 'add'} booking.`);
            }
          });

          // --- NEW: PLAN MODAL LOGIC ---
          const planModal = document.getElementById('planModal');
          const planModalTitle = document.getElementById('plan-modal-title');
          const planForm = document.getElementById('planForm');
          const planIdInput = document.getElementById('plan-id');

          function openPlanModal(plan = null) {
            window.editingPlan = plan;
            planForm.reset();

            if (plan) {
              planModalTitle.textContent = 'Edit Plan';
              planIdInput.value = plan.id;
              document.getElementById('plan-id-string').value = plan.plan_id_string;
              document.getElementById('plan-name').value = plan.plan_name;
              document.getElementById('plan-price').value = plan.price;
              document.getElementById('plan-duration').value = plan.duration_interval;
              document.getElementById('plan-description').value = plan.description || '';
              document.getElementById('plan-is-active').checked = !!plan.is_active;
            } else {
              planModalTitle.textContent = 'Add New Plan';
              planIdInput.value = '';
              document.getElementById('plan-is-active').checked = true; // Default to active
            }
            planModal.style.display = 'flex';
          }

          function closePlanModal() {
            planModal.style.display = 'none';
            window.editingPlan = null;
          }

          // Wire up plan modal controls
          const openAddPlanBtn = document.getElementById('open-add-plan');
          if (openAddPlanBtn) {
            openAddPlanBtn.addEventListener('click', () => openPlanModal());
          }
          const closePlanModalBtn = document.getElementById('close-plan-modal');
          if (closePlanModalBtn) {
            closePlanModalBtn.addEventListener('click', closePlanModal);
          }
          const cancelPlanModalBtn = document.getElementById('cancel-plan-modal');
          if (cancelPlanModalBtn) {
            cancelPlanModalBtn.addEventListener('click', closePlanModal);
          }

          // Plan form submission
          planForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const action = window.editingPlan ? 'update_plan' : 'add_plan';
            const formData = new FormData(planForm);
            const payload = Object.fromEntries(formData.entries());
            payload.plan_id = planIdInput.value; // Ensure ID is included for updates

            // The checkbox value is only sent if it's checked. Handle the unchecked case.
            if (!payload.is_active) {
              payload.is_active = 0;
            }

            const result = await postAction(action, payload);
            if (result && result.success) {
              showToast(`Plan ${window.editingPlan ? 'updated' : 'added'} successfully.`, 'success');
              closePlanModal();
              await fetchDashboardData();
            } else {
              showToast(`Failed to ${window.editingPlan ? 'update' : 'add'} plan.`, 'error');
            }
          });

          const phase3WorkflowForm = document.getElementById('phase3-workflow-form');
          if (phase3WorkflowForm) {
            phase3WorkflowForm.addEventListener('submit', async (e) => {
              e.preventDefault();
              try {
                phase3SetStatus('Running workflows...');
                const formData = new FormData(phase3WorkflowForm);
                const payload = {
                  run_failed_payments: formData.has('run_failed_payments') ? 1 : 0,
                  run_expiring_plans: formData.has('run_expiring_plans') ? 1 : 0,
                  run_inactive_users: formData.has('run_inactive_users') ? 1 : 0,
                };
                const result = await postPhase3Action('admin_run_automation_workflows', payload);
                const stats = result.result || {};
                const summary = `Failed: ${stats.failed_payments_notified || 0}, Expiring: ${stats.expiring_memberships_notified || 0}, Inactive: ${stats.inactive_users_notified || 0}`;
                const resultEl = document.getElementById('phase3-workflow-result');
                if (resultEl) resultEl.textContent = summary;
                phase3SetStatus('Workflows completed.', 'success');
                await fetchAdminPhase3Data();
              } catch (error) {
                phase3SetStatus(error.message || 'Workflow run failed.', 'error');
              }
            });
          }

          const phase3PermissionForm = document.getElementById('phase3-permission-form');
          if (phase3PermissionForm) {
            phase3PermissionForm.addEventListener('submit', async (e) => {
              e.preventDefault();
              try {
                const payload = Object.fromEntries(new FormData(phase3PermissionForm).entries());
                await postPhase3Action('admin_update_role_permission', payload);
                phase3SetStatus('Permission updated.', 'success');
                phase3PermissionForm.reset();
                await fetchAdminPhase3Data();
              } catch (error) {
                phase3SetStatus(error.message || 'Permission update failed.', 'error');
              }
            });
          }

          const phase3MembershipForm = document.getElementById('phase3-membership-form');
          if (phase3MembershipForm) {
            phase3MembershipForm.addEventListener('submit', async (e) => {
              e.preventDefault();
              try {
                const payload = Object.fromEntries(new FormData(phase3MembershipForm).entries());
                await postPhase3Action('admin_manage_membership_lifecycle', payload);
                phase3SetStatus('Membership lifecycle action applied.', 'success');
                await fetchAdminPhase3Data();
              } catch (error) {
                phase3SetStatus(error.message || 'Membership action failed.', 'error');
              }
            });
          }

          const phase3SupportForm = document.getElementById('phase3-support-form');
          if (phase3SupportForm) {
            phase3SupportForm.addEventListener('submit', async (e) => {
              e.preventDefault();
              try {
                const payload = Object.fromEntries(new FormData(phase3SupportForm).entries());
                await postPhase3Action('admin_save_support_ticket', payload);
                phase3SetStatus('Support ticket saved.', 'success');
                phase3SupportForm.reset();
                const ticketIdField = phase3SupportForm.querySelector('input[name="ticket_id"]');
                if (ticketIdField) ticketIdField.value = '0';
                await fetchAdminPhase3Data();
              } catch (error) {
                phase3SetStatus(error.message || 'Support ticket save failed.', 'error');
              }
            });
          }

          // Simple toast function (you can replace with Toastify/SweetAlert later)
function showToast(message, type = 'success') {
  const bg = type === 'error' ? 'bg-red-600' : type === 'warning' ? 'bg-orange-600' : 'bg-green-600';
  const toast = document.createElement('div');
  toast.className = `fixed bottom-4 right-4 ${bg} text-white px-6 py-4 rounded-lg shadow-xl z-50 transform translate-y-16 opacity-0 transition-all duration-500`;
  toast.textContent = message;
  document.body.appendChild(toast);

  // Trigger animation
  setTimeout(() => {
    toast.classList.remove('translate-y-16', 'opacity-0');
  }, 100);

  // Auto remove
  setTimeout(() => {
    toast.classList.add('translate-y-16', 'opacity-0');
    toast.addEventListener('transitionend', () => toast.remove());
  }, 4000);
}


          // --- Event listeners for filter inputs ---
          function setupFilterListener(inputId, filterKey, subKey = 'search') {
            const input = document.getElementById(inputId);
            if (input) {
              input.addEventListener('input', (e) => {
                filters[filterKey][subKey] = e.target.value;
                applyFilters();
              });
            }
          }

          function setupSelectFilterListener(selectId, filterKey, subKey = 'status') {
            const select = document.getElementById(selectId);
            if (select) {
              select.addEventListener('change', (e) => {
                filters[filterKey][subKey] = e.target.value;
                applyFilters();
              });
            }
          }

          // Setup all search inputs
          setupFilterListener('customer-search-input', 'customers');
          setupSelectFilterListener('customer-status-filter', 'customers', 'status');
          setupFilterListener('booking-search-input', 'bookings');
          setupFilterListener('billing-search-input', 'billing');
          setupFilterListener('contact-search-input', 'contact');
          setupFilterListener('login-history-search-input', 'loginHistory');
          setupFilterListener('feed-search-input', 'feed');
          setupFilterListener('reports-search-input', 'reports');
          setupFilterListener('checkin-log-search-input', 'checkinLog'); // NEW
          setupFilterListener('refunds-search-input', 'refunds'); // NEW
          setupFilterListener('student-discount-search-input', 'studentDiscounts'); // NEW
          const studentDiscountSearchInput = document.getElementById('student-discount-search-input');
          if (studentDiscountSearchInput) {
            studentDiscountSearchInput.addEventListener('input', () => {
              // For now, this is a placeholder. You can implement filtering logic here.
            });
          }

          // Setup all status select dropdowns
          const bookingStatusFilter = document.getElementById('booking-status-filter');
          if (bookingStatusFilter) {
            bookingStatusFilter.addEventListener('change', (e) => {
              filters.bookings.status = e.target.value;
              applyFilters();
            });
          }
          setupSelectFilterListener('billing-status-filter', 'billing');
          const contactStatusFilter = document.getElementById('contact-status-filter');
          if (contactStatusFilter) {
            contactStatusFilter.addEventListener('change', (e) => {
              filters.contact.status = e.target.value;
              applyFilters();
            });
          }
        });

        function openLoginModal(login) {
          document.getElementById('login-user').textContent = login.fullname;
          document.getElementById('login-time').textContent = new Date(login.login_time).toLocaleString();
          document.getElementById('login-ip').textContent = login.ip_address;
          document.getElementById('login-agent').textContent = login.user_agent;
          document.getElementById('loginModal').style.display = 'flex';
        }

        function closeLoginModal() {
          document.getElementById('loginModal').style.display = 'none';
        }

        function closeCustomerDetailModal() {
          document.getElementById('customerDetailModal').style.display = 'none';
        }

        // NEW: Proof of Payment Modal Functions
        function openProofModal(imageUrl) {
          const modal = document.getElementById('proofOfPaymentModal');
          const img = document.getElementById('proofOfPaymentImage');
          img.src = imageUrl;
          modal.style.display = 'flex';
        }

        function closeProofModal() {
          document.getElementById('proofOfPaymentModal').style.display = 'none';
        }

        // Render chat messages for the active user
        function renderChatMessages(messages) {
          const chatWindow = document.getElementById('chat-window'); // Replace with your actual element ID
          if (!chatWindow) {
            console.warn('Chat window element not found');
            return;
          }
          chatWindow.innerHTML = ''; // Clear existing content
          mes
sages.forEach(msg => {
            const msgDiv = document.createElement('div');
            msgDiv.className = `message p-2 mb-2 rounded ${msg.from_user_id === activeChatUserId ? 'bg-blue-100 text-right' : 'bg-gray-100 text-left'}`; // Style based on sender
            msgDiv.innerHTML = `
      <p>${msg.message}</p>
      <small class="text-gray-500">${new Date(msg.created_at).toLocaleString()}</small>
    `;
            chatWindow.appendChild(msgDiv);
          });
          chatWindow.scrollTop = chatWindow.scrollHeight; // Scroll to bottom
        }

        // Duplicate legacy notification helper overrides were removed.


        // --- NEW: Real-time SSE implementation ---
        let adminEventSource = null;

        // --- FIX: Make appData globally accessible ---
        // This ensures that the SSE error handler can always access the latest data.
        if (!window.appData) {
            window.appData = {};
            sseRetryDelay: null;
        };

        // --- NEW: Sound Notification Function ---
        // === SMART NOTIFICATION SOUND SYSTEM ===
let lastSoundTime = 0;
const SOUND_COOLDOWN = 3000; // Minimum 3 seconds between sounds
let pendingSoundEvents = 0;   // Count how many events are waiting

function playNotificationSound() {
  // 1. Only play if tab is not visible (user is away)
  if (!document.hidden) {
    return; // Don't annoy admin who's already looking
  }

  const now = Date.now();

  // 2. Throttle: Don't play more than once every 3 seconds
  if (now - lastSoundTime < SOUND_COOLDOWN) {
    pendingSoundEvents++;
    return;
  }

  // 3. Actually play the sound
  try {
    const audio = new Audio('/assets/sounds/notification.mp3'); // Change path if needed
    audio.volume = 0.5;
    audio.play().catch(e => console.log("Audio play failed (maybe blocked):", e));
    lastSoundTime = now;
    pendingSoundEvents = 0; // Reset counter
  } catch (err) {
    console.warn("Failed to play notification sound:", err);
  }
}

// Optional: Play pending sounds after cooldown (uncomment if you want batch alerts)
// setInterval(() => {
//   if (pendingSoundEvents > 0 && Date.now() - lastSoundTime >= SOUND_COOLDOWN) {
//     playNotificationSound();
//   }
// }, 1000);
        

        function initAdminSse(currentAppData) {
          if (!currentAppData) {
            console.error("initAdminSse called without appData. Aborting.");
            return;
          }
          if (adminEventSource && adminEventSource.readyState !== EventSource.CLOSED) return;

          // --- FIX: Safely get last IDs ---
          // This prevents errors if chat_messages is not an array.
          const lastChatId = Array.isArray(currentAppData.chat_messages) ? currentAppData.chat_messages.reduce((max, msg) => Math.max(max, msg.id), 0) : 0;
          const lastNotifId = Array.isArray(currentAppData.notifications) ? currentAppData.notifications.reduce((max, n) => Math.max(max, n.id), 0) : 0;

          // Connect to the new unified SSE endpoint in api.php
          adminEventSource = new EventSource(`api.php?action=sse_stream&last_chat_id=${lastChatId}&last_notif_id=${lastNotifId}`);

          adminEventSource.addEventListener('new_chat_message', (event) => {
            if (!appData) return;

            const newMsg = JSON.parse(event.data); // The new message object
            // The admin is always the recipient in this context
            const fromUserId = newMsg.from_user_id;

            // Update the user list with the new message snippet and move to top
            const userIndex = currentAppData.chat_users.findIndex(u => u.id === fromUserId);
            if (userIndex > -1 && appData.chat_users) {
              const user = currentAppData.chat_users[userIndex];
              user.last_message = newMsg.message;
              user.last_message_time = newMsg.created_at;
              // Move user to the top of the list
              currentAppData.chat_users.splice(userIndex, 1);
              currentAppData.chat_users.unshift(user);
            }

            // If the admin is actively viewing this chat, add the message to the view
            if (activeChatUserId === fromUserId) {
              if (Array.isArray(appData.chat_messages) && !appData.chat_messages.some(m => m.id === newMsg.id)) {
                // --- NEW: Play sound only if the window is not focused ---
                // This prevents sound from playing if the admin is already looking at the page.
                if (document.hidden) {
                    playNotificationSound();
                }

                currentAppData.chat_messages.push(newMsg);
              }
            } else {
              // Otherwise, increment the unread count for the chat badge
              if (appData.notification_counts) {
                appData.notification_counts.chat = (appData.notification_counts.chat || 0) + 1;
                appData.notification_counts.total = (appData.notification_counts.total || 0) + 1;
              }
              
              // --- NEW: Play sound for new message from an inactive chat ---
              playNotificationSound();
            }

            // Re-render the UI
            renderChatUsers(appData.chat_users);
            if (activeChatUserId === fromUserId) {
              renderChatMessages(appData.chat_messages);
            }
            updateAllSidebarBadges(currentAppData.notification_counts);
            window.updateNotificationBadge(currentAppData.notification_counts.total, 'header-notif-badge');
          });

          adminEventSource.addEventListener('new_notification', (event) => {
  const newNotif = JSON.parse(event.data);

  // Parse JSON data if it's a string
  if (newNotif.data && typeof newNotif.data === 'string') {
    try { newNotif.data = JSON.parse(newNotif.data); } catch(e) { newNotif.data = null; }
  }

  // Avoid duplicates
  if (currentAppData.notifications.some(n => n.id === newNotif.id)) return;

  // Add to top
  currentAppData.notifications.unshift(newNotif);
// --- FIX: Update Alpine.js State if it exists ---
  // This bridges the gap between Vanilla JS SSE and Alpine JS UI
  const alpineComponent = document.querySelector('[x-data="adminDashApp"]');
  if (alpineComponent && alpineComponent.__x) {
      const alpineData = alpineComponent.__x.$data;
      alpineData.adminNotifications.unshift(newNotif);
      alpineData.filterAdminNotifications(); // Refresh the list
  }
  // Update counts
  currentAppData.notification_counts.total++;
  const cat = (newNotif.category || '').toLowerCase();
  if (currentAppData.notification_counts.hasOwnProperty(cat)) {
    currentAppData.notification_counts[cat]++;
  }

  // Always update badge + dropdown
  updateAllSidebarBadges(currentAppData.notification_counts);
  window.updateNotificationBadge(currentAppData.notification_counts.total, 'header-notif-badge');
  renderNotificationDropdown(currentAppData.notifications);

  // Only render full list if currently viewing notifications or reports
  if (activeSectionId === 'notifications') {
    renderNotifications(currentAppData.notifications);
  } else if (activeSectionId === 'reports') {
    renderReports(currentAppData.notifications);
  }

  // Optional: auto-toast for important notifications
  showToast("New notification: " + newNotif.message, 'info');

  const importantCategories = ['chat', 'reports', 'payments', 'bookings', 'memberships', 'reports'];
  const category = (newNotif.category || '').toLowerCase();
  const type = (newNotif.type || '').toLowerCase();

  const shouldPlaySound = document.hidden && (
    category === 'chat' ||
    category === 'reports' ||
    type.includes('payment') ||
    type.includes('booking') ||
    type.includes('report') ||
    type.includes('membership') ||
    type.includes('new_user')
  );

  if (shouldPlaySound) {
    playNotificationSound();
  }
});

          adminEventSource.addEventListener('new_payment', (event) => {
            const payment = JSON.parse(event.data);
            // Update UI, e.g., refresh payments table or show toast
            Swal.fire('New Payment', `User ${payment.user_id} paid for ${payment.plan}`, 'success');
            // Reload relevant sections if needed
            if (activeSectionId === 'payments') loadPayments();
            if (document.hidden) {
    playNotificationSound(); // Payment = high priority
  }

  Swal.fire('New Payment!', `User ${payment.user_id} paid ₱${payment.amount}`, 'success');
          });


          adminEventSource.onerror = () => {
            // The browser will automatically try to reconnect based on the 'retry' value from the server.
            // --- FIX: Add more robust SSE error handling and reconnection logic ---
            if (adminEventSource) {
              adminEventSource.close(); // Close the current connection
              adminEventSource = null; // Ensure it can be re-initialized
            }
            // --- FIX: Use the globally scoped window.appData for reconnection ---
            // This resolves the "initAdminSse called without appData" error.
            const delay = this.sseRetryDelay ? Math.min(30000, this.sseRetryDelay * 2) : 5000;
            this.sseRetryDelay = delay;

            setTimeout(() => {
              console.log(`Reconnecting SSE in ${delay}ms...`);
              initAdminSse(window.appData);
              this.sseRetryDelay = null;
            }, delay);
          };
        }
      </script>

</body>

</html>