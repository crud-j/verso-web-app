<?php

declare(strict_types=1);

if (!function_exists('vs_handle_admin_read_actions')) {
    function vs_handle_admin_read_actions(string $action): bool
    {
        if ($action === 'get_dashboard_data' || $action === 'get_notifications' || $action === 'get_chat_data') {
            try {
                $conn = getDbConnection();

                $total_users_q = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE role = 'customer'");
                $total_users_q->execute();
                $total_users_res = $total_users_q->get_result();
                $total_users = $total_users_res->fetch_assoc()['count'] ?? 0;
                $total_users_q->close();

                $new_users_q = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE role = 'customer' AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
                $new_users_q->execute();
                $new_users_res = $new_users_q->get_result();
                $new_users_this_month = $new_users_res->fetch_assoc()['count'] ?? 0;
                $new_users_q->close();

                $workouts_today_q = $conn->prepare("SELECT COUNT(*) as count FROM workouts WHERE date = CURDATE()");
                $workouts_today_q->execute();
                $workouts_today_res = $workouts_today_q->get_result();
                $total_workouts_today = $workouts_today_res->fetch_assoc()['count'] ?? 0;
                $workouts_today_q->close();

                $total_revenue_q = $conn->prepare("SELECT SUM(amount) as total FROM payments WHERE payment_status = 'Completed' OR payment_status = 'Paid'");
                $total_revenue_q->execute();
                $total_revenue = $total_revenue_q->get_result()->fetch_assoc()['total'] ?? 0;
                $total_revenue_q->close();

                $current_month_revenue_q = $conn->prepare("SELECT SUM(amount) as total FROM payments WHERE (payment_status = 'Completed' OR payment_status = 'Paid') AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
                $current_month_revenue_q->execute();
                $current_month_revenue = $current_month_revenue_q->get_result()->fetch_assoc()['total'] ?? 0;
                $current_month_revenue_q->close();

                $last_month_revenue_q = $conn->prepare("SELECT SUM(amount) as total FROM payments WHERE (payment_status = 'Completed' OR payment_status = 'Paid') AND MONTH(created_at) = MONTH(CURDATE() - INTERVAL 1 MONTH) AND YEAR(created_at) = YEAR(CURDATE() - INTERVAL 1 MONTH)");
                $last_month_revenue_q->execute();
                $last_month_revenue = $last_month_revenue_q->get_result()->fetch_assoc()['total'] ?? 0;
                $last_month_revenue_q->close();

                $revenue_percentage_change = 0;
                if ($last_month_revenue > 0) {
                    $revenue_percentage_change = (($current_month_revenue - $last_month_revenue) / $last_month_revenue) * 100;
                } elseif ($current_month_revenue > 0) {
                    $revenue_percentage_change = 100;
                }

                $response = [
                    'stats' => [
                        'total_users' => (int)$total_users,
                        'new_users_this_month' => (int)$new_users_this_month,
                        'total_workouts_today' => (int)$total_workouts_today,
                        'total_revenue' => (float)$total_revenue,
                        'revenue_percentage_change' => round($revenue_percentage_change)
                    ],
                    'csrf_token' => csrf_generate()
                ];

                if ($action === 'get_dashboard_data') {
                    $customers_q = $conn->prepare("SELECT id, fullname, email, picture, membership_status, created_at FROM users WHERE role = 'customer' ORDER BY created_at DESC LIMIT 500");
                    $customers_q->execute();
                    $customers_res = $customers_q->get_result();
                    $response['customers'] = $customers_res->fetch_all(MYSQLI_ASSOC);
                    $customers_q->close();

                    $bookings_q = $conn->prepare("SELECT b.id, b.user_id, IFNULL(u.fullname, 'Unknown') AS fullname, u.picture, b.title, b.date, b.time, COALESCE(b.status, 'Pending') AS status, IFNULL(t.name, 'No Trainer') AS trainer_name FROM bookings b LEFT JOIN users u ON b.user_id = u.id LEFT JOIN trainers t ON b.trainer_id = t.id ORDER BY b.date DESC, b.time DESC LIMIT 500");
                    $bookings_q->execute();
                    $response['bookings'] = $bookings_q->get_result()->fetch_all(MYSQLI_ASSOC);
                    $bookings_q->close();

                    $contacts_q = $conn->prepare("SELECT id, name, email, message, is_read, created_at FROM contact_messages ORDER BY created_at DESC LIMIT 500");
                    $contacts_q->execute();
                    $response['contacts'] = $contacts_q->get_result()->fetch_all(MYSQLI_ASSOC);
                    $contacts_q->close();

                    $payments_q = $conn->prepare("SELECT p.id, p.user_id, IFNULL(u.fullname,'Unknown') AS fullname, u.picture, p.plan, p.amount, p.payment_method, p.payment_status, p.created_at FROM payments p LEFT JOIN users u ON p.user_id = u.id ORDER BY p.created_at DESC LIMIT 500");
                    $payments_q->execute();
                    $response['payments'] = $payments_q->get_result()->fetch_all(MYSQLI_ASSOC);
                    $payments_q->close();

                    $login_q = $conn->prepare("SELECT lh.user_id, u.fullname, u.picture, lh.login_time, lh.ip_address, lh.user_agent FROM login_history lh LEFT JOIN users u ON lh.user_id = u.id ORDER BY lh.login_time DESC LIMIT 500");
                    $login_q->execute();
                    $response['login_history'] = $login_q->get_result()->fetch_all(MYSQLI_ASSOC);
                    $login_q->close();

                    $feed_q = $conn->prepare("SELECT f.id, f.content, f.image, f.created_at, u.id AS author_id, u.fullname AS author_name, u.picture AS author_avatar FROM feed_posts f JOIN users u ON f.user_id = u.id ORDER BY f.created_at DESC LIMIT 100");
                    $feed_q->execute();
                    $response['feed_posts'] = $feed_q->get_result()->fetch_all(MYSQLI_ASSOC);
                    $feed_q->close();
                }

                if ($action === 'get_dashboard_data' || $action === 'get_notifications') {
                    $admin_user_id = intval($_SESSION['user_id'] ?? 1);
                    $notif_q = $conn->prepare("SELECT id, type, message, icon, category, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100");
                    $notif_q->bind_param('i', $admin_user_id);
                    $notif_q->execute();
                    $response['notifications'] = $notif_q->get_result()->fetch_all(MYSQLI_ASSOC);
                    $notif_q->close();
                }

                if ($action === 'get_dashboard_data' || $action === 'get_chat_data' || $action === 'send_message') {
                    $admin_id = intval($_SESSION['user_id'] ?? 0);
                    $selected_user_id = isset($_REQUEST['user_id']) ? intval($_REQUEST['user_id']) : (isset($_REQUEST['to_user_id']) ? intval($_REQUEST['to_user_id']) : null);

                    $users_q = $conn->prepare("
                        SELECT 
                            u.id, u.fullname, u.picture, u.role,
                            MAX(m.created_at) AS last_message_time,
                            (SELECT message FROM chat_messages WHERE id = MAX(m.id)) AS last_message
                        FROM users u
                        JOIN (
                            SELECT to_user_id as other_user_id FROM chat_messages WHERE from_user_id = ?
                            UNION
                            SELECT from_user_id FROM chat_messages WHERE to_user_id = ?
                        ) AS conv_partners ON u.id = conv_partners.other_user_id
                        JOIN chat_messages m ON (m.from_user_id = u.id AND m.to_user_id = ?) OR (m.from_user_id = ? AND m.to_user_id = u.id)
                        WHERE u.id != ? 
                        GROUP BY u.id, u.fullname, u.picture, u.role
                        ORDER BY last_message_time DESC
                    ");
                    $users_q->bind_param("iiiii", $admin_id, $admin_id, $admin_id, $admin_id, $admin_id);
                    $users_q->execute();
                    $response['chat_users'] = $users_q->get_result()->fetch_all(MYSQLI_ASSOC);
                    $users_q->close();

                    if ($selected_user_id) {
                        $messages_q = $conn->prepare("SELECT id, from_user_id, to_user_id, message, created_at, is_read FROM chat_messages WHERE (from_user_id = ? AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = ?) ORDER BY created_at ASC");
                        $messages_q->bind_param("iiii", $admin_id, $selected_user_id, $selected_user_id, $admin_id);
                        $messages_q->execute();
                        $response['chat_messages'] = $messages_q->get_result()->fetch_all(MYSQLI_ASSOC);
                        $messages_q->close();
                    } else {
                        $response['chat_messages'] = [];
                    }
                }

                $conn->close();
                json_response($response);
            } catch (Exception $e) {
                json_response(['error' => 'Server error while fetching data.'], 500);
            }

            return true;
        }

        if ($action === 'get_signup_trends') {
            $period = $_GET['period'] ?? 'monthly';
            $conn = getDbConnection();
            $labels = [];
            $data = [];

            if ($period === 'monthly') {
                $query = "SELECT DATE_FORMAT(created_at, '%b %Y') AS label, COUNT(id) AS count 
                          FROM users 
                          WHERE role = 'customer' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) 
                          GROUP BY YEAR(created_at), MONTH(created_at)
                          ORDER BY created_at ASC";
                $stmt = $conn->prepare($query);
            } elseif ($period === 'weekly') {
                $query = "SELECT CONCAT('Week ', WEEK(created_at, 1)) AS label, COUNT(id) AS count 
                          FROM users 
                          WHERE role = 'customer' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 WEEK) 
                          GROUP BY YEAR(created_at), WEEK(created_at, 1)
                          ORDER BY created_at ASC";
                $stmt = $conn->prepare($query);
            } else {
                $query = "SELECT DATE_FORMAT(created_at, '%b %d') AS label, COUNT(id) AS count 
                          FROM users 
                          WHERE role = 'customer' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) 
                          GROUP BY DATE(created_at)
                          ORDER BY created_at ASC";
                $stmt = $conn->prepare($query);
            }

            if ($stmt) {
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) {
                    $labels[] = $row['label'];
                    $data[] = (int)$row['count'];
                }
                $stmt->close();
            }

            $conn->close();
            json_response(['labels' => $labels, 'data' => $data]);
            return true;
        }

        if ($action === 'get_revenue_trends') {
            $period = $_GET['period'] ?? 'monthly';
            $conn = getDbConnection();
            $labels = [];
            $data = [];
            $status_filter = "payment_status = 'Completed' OR payment_status = 'Paid'";

            if ($period === 'monthly') {
                $query = "SELECT DATE_FORMAT(created_at, '%b %Y') AS label, SUM(amount) AS total 
                          FROM payments 
                          WHERE ({$status_filter}) AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) 
                          GROUP BY YEAR(created_at), MONTH(created_at)
                          ORDER BY created_at ASC";
                $stmt = $conn->prepare($query);
            } elseif ($period === 'weekly') {
                $query = "SELECT CONCAT('Week ', WEEK(created_at, 1)) AS label, SUM(amount) AS total 
                          FROM payments 
                          WHERE ({$status_filter}) AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 WEEK) 
                          GROUP BY YEAR(created_at), WEEK(created_at, 1)
                          ORDER BY created_at ASC";
                $stmt = $conn->prepare($query);
            } else {
                $query = "SELECT DATE_FORMAT(created_at, '%b %d') AS label, SUM(amount) AS total 
                          FROM payments 
                          WHERE ({$status_filter}) AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) 
                          GROUP BY DATE(created_at)
                          ORDER BY created_at ASC";
                $stmt = $conn->prepare($query);
            }

            if ($stmt) {
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) {
                    $labels[] = $row['label'];
                    $data[] = (float)$row['total'];
                }
                $stmt->close();
            }

            $conn->close();
            json_response(['labels' => $labels, 'data' => $data]);
            return true;
        }

        if ($action === 'get_plan_distribution') {
            $conn = getDbConnection();
            $labels = [];
            $data = [];
            $query = "SELECT plan, COUNT(id) AS count FROM memberships WHERE status = 'active' GROUP BY plan ORDER BY count DESC";
            $stmt = $conn->prepare($query);

            if ($stmt) {
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) {
                    $labels[] = $row['plan'];
                    $data[] = (int)$row['count'];
                }
                $stmt->close();
            }
            $conn->close();
            json_response(['labels' => $labels, 'data' => $data]);
            return true;
        }

        return false;
    }
}
