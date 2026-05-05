<?php

declare(strict_types=1);

if (!function_exists('vs_handle_admin_payment_actions')) {
    function vs_handle_admin_payment_actions(string $action, mysqli $conn): bool
    {
        $projectRoot = dirname(__DIR__, 2);

        if ($action === 'update_payment_status') {
            $id = intval($_POST['id'] ?? 0);
            $status = vs_normalize_payment_status((string)($_POST['status'] ?? ''));
            if ($id <= 0 || $status === null) {
                $conn->close();
                json_response(['error' => 'Invalid payment status or parameters.'], 400);
            }
            $stmt = $conn->prepare("UPDATE payments SET payment_status = ? WHERE id = ?");
            $stmt->bind_param('si', $status, $id);
            $ok = $stmt->execute();
            $stmt->close();
            $conn->close();
            json_response(['success' => (bool)$ok, 'csrf_token' => $_SESSION['csrf_token']]);
            return true;
        }

        if ($action === 'confirm_manual_payment' || $action === 'confirm_payment') {
            $payment_id = intval($_POST['payment_id'] ?? 0);
            if ($payment_id <= 0) {
                json_response(['error' => 'Invalid payment ID.'], 400);
            }

            $conn->begin_transaction();
            try {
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

                $update_payment_stmt = $conn->prepare("UPDATE payments SET payment_status = 'Completed' WHERE id = ?");
                $update_payment_stmt->bind_param('i', $payment_id);
                $update_payment_stmt->execute();
                $update_payment_stmt->close();

                if ($action === 'confirm_manual_payment' && !$user_id) {
                    $conn->commit();
                    json_response(['success' => true, 'message' => 'Walk-in payment confirmed.', 'csrf_token' => $_SESSION['csrf_token']]);
                }

                $update_user_stmt = $conn->prepare("UPDATE users SET membership_status = 'active' WHERE id = ?");
                $update_user_stmt->bind_param('i', $user_id);
                $update_user_stmt->execute();
                $update_user_stmt->close();

                $start_date = date('Y-m-d');
                $end_date_interval = 'P1M';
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

                $user_details_q = $conn->prepare("SELECT fullname, email FROM users WHERE id = ?");
                $user_details_q->bind_param('i', $user_id);
                $user_details_q->execute();
                $user_details = $user_details_q->get_result()->fetch_assoc();
                $user_details_q->close();

                if ($user_details) {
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

                    $email_subject = 'Your VersoGym Membership is Active!';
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

            return true;
        }

        if ($action === 'reset_revenue') {
            $period = $_POST['period'] ?? '';
            if (!in_array($period, ['monthly', 'yearly'], true)) {
                json_response(['error' => 'Invalid period specified.'], 400);
            }

            $interval = ($period === 'monthly') ? '1 MONTH' : '1 YEAR';
            $query = "UPDATE payments SET payment_status = 'archived' WHERE created_at < DATE_SUB(NOW(), INTERVAL $interval) AND payment_status IN ('Completed', 'Paid')";

            $stmt = $conn->prepare($query);
            $ok = $stmt->execute();
            $affected_rows = $stmt->affected_rows;
            $stmt->close();

            json_response(['success' => $ok, 'message' => "Revenue reset complete. {$affected_rows} payment(s) older than 1 {$period} have been archived."]);
            return true;
        }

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
                $check_stmt = $conn->prepare('SELECT amount, payment_status FROM payments WHERE id = ?');
                $check_stmt->bind_param('i', $payment_id);
                $check_stmt->execute();
                $payment_data = $check_stmt->get_result()->fetch_assoc();
                $check_stmt->close();

                if (!$payment_data) {
                    throw new Exception('Payment record not found.');
                }

                if (in_array($payment_data['payment_status'], vs_payment_refund_blocked_statuses(), true)) {
                    throw new Exception('This payment has already been refunded or cancelled.');
                }

                if ($amount > ($payment_data['amount'] + 1)) {
                    throw new Exception("Refund amount (₱{$amount}) cannot exceed original payment (₱{$payment_data['amount']}).");
                }

                require_once $projectRoot . '/backend/PayMongoHelper.php';
                $refund_data = PayMongoHelper::createRefund($paymongo_payment_id, $amount, $reason);

                $refund_attributes = $refund_data['data']['attributes'] ?? [];
                if (!$refund_data || !in_array($refund_attributes['status'] ?? '', ['succeeded', 'pending', 'paid'], true)) {
                    throw new Exception('PayMongo refund failed or did not return a success status. Status: ' . ($refund_attributes['status'] ?? 'unknown'));
                }
                $paymongo_refund_id = $refund_data['data']['id'];

                $admin_user_id = intval($_SESSION['user_id']);
                $log_refund_stmt = $conn->prepare('INSERT INTO refunds (payment_id, paymongo_refund_id, amount, reason, notes, admin_user_id) VALUES (?, ?, ?, ?, ?, ?)');
                $log_refund_stmt->bind_param('isdssi', $payment_id, $paymongo_refund_id, $amount, $reason, $notes, $admin_user_id);
                $log_refund_stmt->execute();
                $log_refund_stmt->close();

                $update_stmt = $conn->prepare("UPDATE payments SET payment_status = 'Refunded' WHERE id = ?");
                $update_stmt->bind_param('i', $payment_id);
                $update_stmt->execute();
                $update_stmt->close();

                $payment_info_q = $conn->prepare('SELECT user_id FROM payments WHERE id = ?');
                $payment_info_q->bind_param('i', $payment_id);
                $payment_info_q->execute();
                $user_id = $payment_info_q->get_result()->fetch_assoc()['user_id'] ?? null;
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

            return true;
        }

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

            $max_proof_bytes = 5 * 1024 * 1024;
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

            $proof_dir = $projectRoot . '/uploads/proofs/refunds/';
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
                $check_stmt = $conn->prepare('SELECT user_id, amount, payment_status FROM payments WHERE id = ?');
                $check_stmt->bind_param('i', $payment_id);
                $check_stmt->execute();
                $payment_data = $check_stmt->get_result()->fetch_assoc();
                $check_stmt->close();

                if (!$payment_data) {
                    throw new Exception('Payment record not found.');
                }
                if (in_array($payment_data['payment_status'], vs_payment_refund_blocked_statuses(), true)) {
                    throw new Exception('This payment has already been refunded or cancelled.');
                }
                if ($amount > $payment_data['amount']) {
                    throw new Exception('Refund amount cannot exceed original payment.');
                }

                $admin_user_id = intval($_SESSION['user_id']);
                $manual_refund_id = 'manual_' . time();
                $notes_with_proof = $notes;
                if (!empty($proof_rel_path)) {
                    $notes_with_proof = trim($notes_with_proof . "\nRefund proof: " . $proof_rel_path);
                }
                $log_refund_stmt = $conn->prepare('INSERT INTO refunds (payment_id, paymongo_refund_id, amount, reason, notes, admin_user_id) VALUES (?, ?, ?, ?, ?, ?)');
                $log_refund_stmt->bind_param('isdssi', $payment_id, $manual_refund_id, $amount, $reason, $notes_with_proof, $admin_user_id);
                $log_refund_stmt->execute();
                $log_refund_stmt->close();

                $update_stmt = $conn->prepare("UPDATE payments SET payment_status = 'Refunded' WHERE id = ?");
                $update_stmt->bind_param('i', $payment_id);
                $update_stmt->execute();
                $update_stmt->close();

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

            return true;
        }

        return false;
    }
}
