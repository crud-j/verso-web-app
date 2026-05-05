<?php

declare(strict_types=1);

if (!function_exists('vs_handle_payment_actions')) {
    function vs_handle_payment_actions(string $action, int $user_id): bool
    {
        $projectRoot = dirname(__DIR__, 2);

        if ($action === 'create_gcash_payment') {
            try {
                require_once $projectRoot . '/backend/PayMongoHelper.php';
                $conn = getDbConnection();

                $amount = (float)($_POST['amount'] ?? 0);
                $name = clean_input($_POST['name'] ?? '');
                $email = clean_input($_POST['email'] ?? '');
                $phone = clean_input($_POST['phone'] ?? '');
                $gcash_reference = preg_replace('/\D+/', '', clean_input($_POST['gcash_reference'] ?? ''));

                $name = preg_replace('/\s+/', ' ', trim($name));
                $phone = preg_replace('/\s+/', '', trim($phone));

                if ($amount <= 0 || $amount > 500000) {
                    json_response(['error' => 'Invalid payment amount.'], 400);
                }

                if (!preg_match('/^[A-Za-z][A-Za-z\s\.\'\-\*]{1,69}$/', $name)) {
                    json_response(['error' => 'Invalid GCash account name format.'], 400);
                }

                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    json_response(['error' => 'Invalid email address.'], 400);
                }

                $phoneDigits = preg_replace('/\D+/', '', $phone);
                if (!ctype_digit($phoneDigits) || strlen($phoneDigits) < 10 || strlen($phoneDigits) > 13) {
                    json_response(['error' => 'Invalid phone number format.'], 400);
                }

                if (!ctype_digit($gcash_reference) || strlen($gcash_reference) !== 13) {
                    json_response(['error' => 'Invalid GCash reference number. It must be 13 digits.'], 400);
                }

                $proof_path = null;
                if (!isset($_FILES['proof_of_payment']) || $_FILES['proof_of_payment']['error'] !== UPLOAD_ERR_OK) {
                    throw new Exception('Proof of payment is required. Please upload a valid receipt screenshot.');
                }
                if (isset($_FILES['proof_of_payment']) && $_FILES['proof_of_payment']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['proof_of_payment'];
                    $allowed_mimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

                    $detectedMime = '';
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    if ($finfo) {
                        $detectedMime = (string)finfo_file($finfo, $file['tmp_name']);
                        finfo_close($finfo);
                    }

                    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
                    $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

                    if (!in_array($detectedMime, $allowed_mimes, true) || !in_array($ext, $allowed_exts, true)) {
                        throw new Exception('Invalid file type for proof of payment. Only JPG, PNG, GIF, WEBP are allowed.');
                    }

                    if (@getimagesize($file['tmp_name']) === false) {
                        throw new Exception('Invalid proof of payment image file.');
                    }

                    if ($file['size'] > 5 * 1024 * 1024) {
                        throw new Exception('Proof of payment file is too large. Maximum size is 5MB.');
                    }
                    $upload_dir = $projectRoot . '/uploads/proofs/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0775, true);
                    }
                    $filename = 'proof_' . $user_id . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
                    $destination = $upload_dir . $filename;
                    if (move_uploaded_file($file['tmp_name'], $destination)) {
                        $proof_path = 'uploads/proofs/' . $filename;
                    } else {
                        throw new Exception('Failed to save proof of payment image.');
                    }
                }

                $student_proof_path = null;
                if (isset($_FILES['student_proof']) && $_FILES['student_proof']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['student_proof'];
                    $allowed_mimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

                    $detectedMime = '';
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    if ($finfo) {
                        $detectedMime = (string)finfo_file($finfo, $file['tmp_name']);
                        finfo_close($finfo);
                    }

                    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
                    $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

                    if (!in_array($detectedMime, $allowed_mimes, true) || !in_array($ext, $allowed_exts, true)) {
                        throw new Exception('Invalid file type for student proof. Only JPG, PNG, GIF, WEBP are allowed.');
                    }
                    if (@getimagesize($file['tmp_name']) === false) {
                        throw new Exception('Invalid student proof image file.');
                    }
                    if ($file['size'] > 5 * 1024 * 1024) {
                        throw new Exception('Student proof file is too large. Maximum size is 5MB.');
                    }
                    $upload_dir = $projectRoot . '/uploads/student_proofs/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0775, true);
                    }
                    $filename = 'student_id_' . $user_id . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
                    $destination = $upload_dir . $filename;
                    if (move_uploaded_file($file['tmp_name'], $destination)) {
                        $student_proof_path = 'uploads/student_proofs/' . $filename;
                    } else {
                        throw new Exception('Failed to save student proof image.');
                    }
                }

                if ($amount <= 0 || empty($name) || empty($email) || empty($phone)) {
                    json_response(['error' => 'Invalid amount or billing details provided.'], 400);
                }

                if (!empty($gcash_reference)) {
                    $ref_stmt = $conn->prepare("SELECT id FROM payments WHERE REPLACE(reference_no, ' ', '') = ? AND payment_status NOT IN ('Failed', 'Refunded', 'Cancelled') LIMIT 1");
                    $ref_stmt->bind_param('s', $gcash_reference);
                    $ref_stmt->execute();
                    $existing_ref = $ref_stmt->get_result()->fetch_assoc();
                    $ref_stmt->close();

                    if ($existing_ref) {
                        throw new Exception('This GCash reference number has already been used. Please use a new reference number for this transaction.');
                    }
                }

                $billing = ['name' => $name, 'email' => $email, 'phone' => $phone];
                $returnUrl = BASE_URL . '/customerdash.php';

                $metadata = [
                    'user_id' => (string)$user_id,
                    'payment_type' => '',
                    'plan_id' => '',
                    'plan_name' => '',
                    'amount_php' => number_format($amount, 2),
                    'created_at' => gmdate('Y-m-d H:i:s'),
                    'source' => 'versogym_web',
                    'payment_method' => 'GCash',
                    'gcash_reference' => $gcash_reference,
                ];

                $paymentType = $_POST['type'] ?? '';
                $planId = '';
                $planName = '';
                $bookingId = null;

                if ($paymentType === 'booking') {
                    $trainerId = (int)($_POST['trainer_id'] ?? 0);
                    $bookingDate = clean_input($_POST['date'] ?? '');
                    $bookingTime = clean_input($_POST['time'] ?? '');
                    $planId = clean_input($_POST['planId'] ?? 'single_session');
                    $planName = clean_input($_POST['planName'] ?? 'Coaching Session');

                    if ($trainerId <= 0 || empty($bookingDate) || empty($bookingTime)) {
                        json_response(['error' => 'Invalid booking details. Trainer, date, and time are required.'], 400);
                    }

                    if (has_existing_booking_slot($conn, $user_id, $trainerId, $bookingDate, $bookingTime)) {
                        json_response(['error' => 'You already have a booking request for this trainer and schedule. Please check your schedule first.'], 409);
                    }

                    if (is_booking_slot_full($conn, $trainerId, $bookingDate)) {
                        json_response([
                            'error' => 'The selected trainer schedule is currently full for that date. You can join the waitlist and be auto-enrolled when a slot opens.',
                            'slot_full' => true,
                            'trainer_id' => $trainerId,
                            'date' => $bookingDate,
                            'time' => $bookingTime,
                        ], 409);
                    }

                    $workout_title = 'Coaching Session (' . $planId . ')';
                    $workout_status = 'Pending';
                    $notes = clean_input($_POST['notes'] ?? '');
                    $stmt_booking = $conn->prepare("INSERT INTO bookings (user_id, title, date, time, status, notes, trainer_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt_booking->bind_param('isssssi', $user_id, $workout_title, $bookingDate, $bookingTime, $workout_status, $notes, $trainerId);
                    if (!$stmt_booking->execute()) {
                        throw new Exception($stmt_booking->error);
                    }
                    $bookingId = $stmt_booking->insert_id;
                    $stmt_booking->close();

                    $metadata['payment_type'] = 'booking';
                    $metadata['plan_id'] = $planId;
                    $metadata['plan_name'] = $planName;
                    $metadata['trainer_id'] = (string)$trainerId;
                    $metadata['booking_date'] = $bookingDate;
                    $metadata['booking_time'] = $bookingTime;
                    $metadata['booking_id'] = (string)$bookingId;
                    $metadata['reference'] = 'BOOK-' . $user_id . '-' . time();
                } elseif ($paymentType === 'membership') {
                    $planId = clean_input($_POST['planId'] ?? 'membership');
                    $planName = clean_input($_POST['planName'] ?? 'Standard Membership');

                    if (has_recent_pending_payment($conn, $user_id, $planName, $amount, 10)) {
                        json_response(['error' => 'A similar membership payment is already pending confirmation. Please wait for verification before submitting again.'], 409);
                    }

                    $metadata['payment_type'] = 'membership';
                    $metadata['plan_id'] = $planId;
                    $metadata['plan_name'] = $planName;
                    $metadata['reference'] = 'MEM-' . $user_id . '-' . time();
                } else {
                    json_response(['error' => 'Invalid payment type specified.'], 400);
                }

                if ($paymentType === 'booking' && has_recent_pending_payment($conn, $user_id, $planName, $amount, 10)) {
                    json_response(['error' => 'A similar booking payment is already pending confirmation. Please wait before submitting another one.'], 409);
                }

                $payment_status = 'Pending Confirmation';
                $payment_method = 'GCash';
                $stmt_pay = $conn->prepare("INSERT INTO payments (user_id, plan, amount, payment_method, payment_status, reference_no, gcash_name, booking_id, proof_of_payment_path, student_proof_path, paymongo_source_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $source_id_placeholder = null;
                $stmt_pay->bind_param('isdssssisss', $user_id, $planName, $amount, $payment_method, $payment_status, $gcash_reference, $name, $bookingId, $proof_path, $student_proof_path, $source_id_placeholder);
                if (!$stmt_pay->execute()) {
                    throw new Exception($stmt_pay->error);
                }
                $payment_id = $stmt_pay->insert_id;
                $stmt_pay->close();

                $metadata['payment_db_id'] = (string)$payment_id;
                $metadata = array_map('strval', $metadata);

                $sourceResponse = PayMongoHelper::createGcashSource($amount, $metadata, $returnUrl, $billing);

                if ($sourceResponse['success']) {
                    if (isset($sourceResponse['source_id'])) {
                        $source_id = $sourceResponse['source_id'];
                        $update_source_stmt = $conn->prepare('UPDATE payments SET paymongo_source_id = ? WHERE id = ?');
                        $update_source_stmt->bind_param('si', $source_id, $payment_id);
                        $update_source_stmt->execute();
                        $update_source_stmt->close();
                    }

                    $customer_notif_msg = "Your payment for '{$planName}' is being processed. Please wait for admin confirmation.";
                    $customer_notif_data = [
                        'type' => 'payment_submitted',
                        'title' => 'Payment Submitted',
                        'subtitle' => 'Awaiting Admin Confirmation',
                        'plan' => $planName,
                        'amount' => $amount,
                        'payment_method' => $payment_method,
                        'reference_no' => $gcash_reference,
                        'link' => 'last_transaction'
                    ];
                    create_notification($conn, $user_id, 'payment_submitted', $customer_notif_msg, 'Billing', 'pending_actions', $customer_notif_data);

                    $admin_notif_msg = "New payment from '{$name}' for '{$planName}' (₱{$amount}) is awaiting confirmation.";
                    $admin_notif_data = [
                        'payment_id' => $payment_id,
                        'user_id' => $user_id,
                        'customer_name' => $name,
                        'plan' => $planName,
                        'amount' => $amount,
                        'link' => 'billing'
                    ];
                    notify_all_admins($conn, 'payment_submitted', $admin_notif_msg, 'Billing', 'payments', $admin_notif_data);

                    json_response(['success' => true, 'checkout_url' => $sourceResponse['checkout_url']]);
                }

                $stmt_fail = $conn->prepare('UPDATE payments SET payment_status = \'Failed\', notes = ? WHERE id = ?');
                $fail_message = $sourceResponse['error'] ?? 'PayMongo source creation failed.';
                $stmt_fail->bind_param('si', $fail_message, $payment_id);
                $stmt_fail->execute();
                $stmt_fail->close();
                throw new Exception($fail_message);
            } catch (Exception $e) {
                error_log('PayMongo Source Creation Error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
                $errorMessage = $e->getMessage() ?: 'Payment processing failed. Please try again.';
                $statusCode = 500;
                if (stripos($errorMessage, 'already') !== false || stripos($errorMessage, 'duplicate') !== false) {
                    $statusCode = 409;
                } elseif (stripos($errorMessage, 'too many') !== false) {
                    $statusCode = 429;
                }
                json_response(['error' => $errorMessage], $statusCode);
            } finally {
                if (isset($conn) && $conn && $conn->thread_id) {
                    $conn->close();
                }
            }

            return true;
        }

        if ($action === 'create_booking_payment') {
            $conn = getDbConnection();

            $trainer_id = intval($_POST['trainer_id'] ?? 0);
            $date = clean_input($_POST['date'] ?? '');
            $time = clean_input($_POST['time'] ?? '');
            $notes = clean_input($_POST['notes'] ?? '');
            $package_id = clean_input($_POST['package_id'] ?? '');
            $amount = floatval($_POST['amount'] ?? 0);
            $gcash_name = clean_input($_POST['gcash_name'] ?? '');
            $gcash_reference = preg_replace('/\D+/', '', clean_input($_POST['gcash_reference'] ?? ''));

            $first_name = clean_input($_POST['first_name'] ?? '');
            $last_name = clean_input($_POST['last_name'] ?? '');
            $email = clean_input($_POST['email'] ?? '');
            $phone = clean_input($_POST['phone'] ?? '');

            $gcash_name = preg_replace('/\s+/', ' ', trim($gcash_name));
            $phone = preg_replace('/\s+/', '', trim($phone));

            if ($amount <= 0 || $amount > 500000) {
                json_response(['error' => 'Invalid payment amount.'], 400);
            }

            if (!preg_match('/^[A-Za-z][A-Za-z\s\.\'\-\*]{1,69}$/', $gcash_name)) {
                json_response(['error' => 'Invalid GCash account name format.'], 400);
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                json_response(['error' => 'Invalid email address.'], 400);
            }

            $phoneDigits = preg_replace('/\D+/', '', $phone);
            if (!ctype_digit($phoneDigits) || strlen($phoneDigits) < 10 || strlen($phoneDigits) > 13) {
                json_response(['error' => 'Invalid phone number format.'], 400);
            }

            $ref_digits_only = preg_replace('/\s+/', '', $gcash_reference);
            if (!ctype_digit($ref_digits_only) || strlen($ref_digits_only) !== 13) {
                json_response(['error' => 'Invalid GCash Reference Number. It must be 13 digits.'], 400);
            }

            if ($trainer_id <= 0 || empty($date) || empty($time) || empty($package_id) || $amount <= 0 || empty($gcash_name) || empty($first_name) || empty($last_name) || empty($email)) {
                json_response(['error' => 'Missing or invalid required booking/payment fields.'], 400);
            }

            if (has_existing_booking_slot($conn, $user_id, $trainer_id, $date, $time)) {
                json_response(['error' => 'You already have a booking request for this trainer and schedule. Please check your schedule first.'], 409);
            }

            if (is_booking_slot_full($conn, $trainer_id, $date)) {
                json_response([
                    'error' => 'The selected trainer schedule is currently full for that date. You can join the waitlist and be auto-enrolled when a slot opens.',
                    'slot_full' => true,
                    'trainer_id' => $trainer_id,
                    'date' => $date,
                    'time' => $time,
                ], 409);
            }

            try {
                $conn->begin_transaction();

                $proof_of_payment_path = null;
                if (!isset($_FILES['proof_of_payment']) || $_FILES['proof_of_payment']['error'] !== UPLOAD_ERR_OK) {
                    throw new Exception('Proof of payment is required. Please upload a valid receipt screenshot.');
                }
                if (isset($_FILES['proof_of_payment']) && $_FILES['proof_of_payment']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['proof_of_payment'];

                    $allowed_mimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

                    $detectedMime = '';
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    if ($finfo) {
                        $detectedMime = (string)finfo_file($finfo, $file['tmp_name']);
                        finfo_close($finfo);
                    }

                    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
                    $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

                    if (!in_array($detectedMime, $allowed_mimes, true) || !in_array($ext, $allowed_exts, true)) {
                        throw new Exception('Invalid file type for proof of payment. Only JPG, PNG, GIF, WEBP are allowed.');
                    }
                    if (@getimagesize($file['tmp_name']) === false) {
                        throw new Exception('Invalid proof of payment image file.');
                    }
                    if ($file['size'] > 5 * 1024 * 1024) {
                        throw new Exception('Proof of payment file is too large. Maximum size is 5MB.');
                    }

                    $upload_dir = $projectRoot . '/uploads/proofs/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0775, true);
                    }
                    $filename = 'proof_' . $user_id . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
                    $destination = $upload_dir . $filename;

                    if (move_uploaded_file($file['tmp_name'], $destination)) {
                        $proof_of_payment_path = 'uploads/proofs/' . $filename;
                    } else {
                        throw new Exception('Failed to save the uploaded proof of payment.');
                    }
                }

                if (!empty($gcash_reference)) {
                    $ref_stmt = $conn->prepare("SELECT id FROM payments WHERE REPLACE(reference_no, ' ', '') = ? AND payment_status NOT IN ('Failed', 'Refunded', 'Cancelled') LIMIT 1");
                    $ref_stmt->bind_param('s', $gcash_reference);
                    $ref_stmt->execute();
                    $existing_ref = $ref_stmt->get_result()->fetch_assoc();
                    $ref_stmt->close();

                    if ($existing_ref) {
                        throw new Exception('This GCash reference number has already been used. Please use a new reference number for this transaction.');
                    }
                }

                $workout_title = 'Coaching Session (' . $package_id . ')';
                $workout_status = 'Pending';
                $stmt_booking = $conn->prepare('INSERT INTO bookings (user_id, title, date, time, status, notes, trainer_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $stmt_booking->bind_param('isssssi', $user_id, $workout_title, $date, $time, $workout_status, $notes, $trainer_id);
                if (!$stmt_booking->execute()) {
                    throw new Exception($stmt_booking->error);
                }
                $booking_id = $stmt_booking->insert_id;
                $stmt_booking->close();

                $payment_status = 'Pending Confirmation';
                $payment_method = 'GCash';
                $plan_name = 'Booking: ' . $workout_title;

                if (has_recent_pending_payment($conn, $user_id, $plan_name, $amount, 10)) {
                    throw new Exception('A similar booking payment is already pending confirmation. Please wait before submitting another one.');
                }

                $stmt_pay = $conn->prepare('INSERT INTO payments (user_id, plan, amount, payment_method, payment_status, reference_no, gcash_name, booking_id, proof_of_payment_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt_pay->bind_param('isdssssis', $user_id, $plan_name, $amount, $payment_method, $payment_status, $gcash_reference, $gcash_name, $booking_id, $proof_of_payment_path);
                if (!$stmt_pay->execute()) {
                    throw new Exception($stmt_pay->error);
                }
                $stmt_pay->close();

                $user_info_q = $conn->query("SELECT fullname FROM users WHERE id = $user_id");
                $user_info = $user_info_q->fetch_assoc();
                $user_fullname = $user_info['fullname'] ?? "User ID: $user_id";
                $notif_msg_admin = "New booking from '{$user_fullname}' for {$workout_title} on {$date}. Payment requires confirmation.";
                notify_all_admins($conn, 'new_booking', $notif_msg_admin, 'Bookings', 'book_online', ['user_id' => $user_id, 'booking_id' => $booking_id]);

                $trainer_name_q = $conn->query("SELECT name FROM trainers WHERE id = $trainer_id");
                $trainer_name = $trainer_name_q->fetch_assoc()['name'] ?? 'N/A';
                $customer_notif_msg = "Your booking request for '{$workout_title}' on {$date} at {$time} with {$trainer_name} has been received and is awaiting confirmation.";
                $customer_notif_data = [
                    'type' => 'booking_received',
                    'title' => 'Booking Request Received',
                    'subtitle' => 'Awaiting Confirmation',
                    'service' => $workout_title,
                    'trainer_name' => $trainer_name,
                    'date' => $date,
                    'time' => $time,
                    'status' => 'Pending',
                    'link' => 'schedule'
                ];
                create_notification($conn, $user_id, 'booking_received', $customer_notif_msg, 'Bookings', 'pending_actions', $customer_notif_data);

                $email_subject = 'Your VersoGym Booking Request is Received';
                $email_body = get_booking_confirmation_template($user_fullname, $workout_title, $trainer_name, $date, $time);
                $email_html = get_email_base_template($email_subject, $email_body);
                send_email($email, $user_fullname, $email_subject, $email_html);

                $conn->commit();
                json_response(['success' => true, 'csrf_token' => csrf_generate()]);
            } catch (Exception $e) {
                $conn->rollback();
                error_log('Booking/Payment Creation Error: ' . $e->getMessage());
                $errorMessage = $e->getMessage() ?: 'Database error during booking and payment processing.';
                $statusCode = 500;
                if (stripos($errorMessage, 'already') !== false || stripos($errorMessage, 'duplicate') !== false) {
                    $statusCode = 409;
                } elseif (stripos($errorMessage, 'too many') !== false) {
                    $statusCode = 429;
                }
                json_response(['error' => $errorMessage, 'csrf_token' => csrf_generate()], $statusCode);
            } finally {
                if ($conn && $conn->thread_id) {
                    $conn->close();
                }
            }

            return true;
        }

        return false;
    }
}
