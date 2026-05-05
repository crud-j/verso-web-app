// backend/paymongo/paymongo_webhook.php (ensure handling source.chargeable and payment.paid)
<?php
require_once('vendor/autoload.php');

// paymongo_webhook.php
// Handles PayMongo webhook events for GCash (Sources API flow).
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../PayMongoHelper.php';
require_once __DIR__ . '/../shared_functions.php';
require_once __DIR__ . '/../notification_helper.php';


$payload = @file_get_contents('php://input');
$signatureHeader = $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '';

// === 1. Verify Webhook Signature ===
if (!PayMongoHelper::verifyWebhookSignature($payload, $signatureHeader)) {
    http_response_code(400);
    exit(json_encode(['error' => 'Invalid signature']));
}

// Decode the event payload from PayMongo.
$event = json_decode($payload, true);
if (!$event || !isset($event['data']['attributes']['type'])) {
    http_response_code(400);
    exit(json_encode(['error' => 'Invalid payload']));
}

$eventType = $event['data']['attributes']['type'];

// === 2. Handle the 'source.chargeable' event. This is the main event for this flow. ===
// This event is sent when the customer has successfully authorized the payment via GCash.
if ($eventType === 'source.chargeable') {
    $source = $event['data']['attributes']['data'] ?? [];
    $sourceId = $source['id'] ?? '';
    // PayMongo amounts are in centavos, so we convert to pesos.
    $amount = ($source['attributes']['amount'] ?? 0) / 100;
    $metadata = $source['attributes']['metadata'] ?? []; // This is the metadata you sent
    $userId = isset($metadata['user_id']) ? (int)$metadata['user_id'] : 0;
    $paymentType = clean_input($metadata['payment_type'] ?? ($metadata['type'] ?? '')); // 'membership' or 'booking'
    $planIdString = clean_input($metadata['plan_id_string'] ?? ($metadata['plan_id'] ?? ''));
    $gcashReference = clean_input($metadata['gcash_reference'] ?? '');
    $metadataPaymentDbId = isset($metadata['payment_db_id']) ? (int)$metadata['payment_db_id'] : 0;
    $metadataBookingId = isset($metadata['booking_id']) ? (int)$metadata['booking_id'] : 0;
    $planName = clean_input($metadata['plan_name'] ?? 'Membership');

    if ($userId <= 0 || $amount <= 0 || !in_array($paymentType, ['membership', 'booking'], true)) {
        // If metadata is missing, we can't process the payment. Log and return an error.
        error_log(
            "PayMongo Webhook: Invalid metadata in source.chargeable. " .
            "Payload: " . substr($payload, 0, 500)
        );
        http_response_code(400);
        exit(json_encode(['error' => 'Invalid metadata']));
    }

    $client = get_paymongo_client();
    if (!$client) {
        http_response_code(500);
        exit(json_encode(['error' => 'PayMongo client not initialized']));
    }

    $conn = getDbConnection();
    $conn->begin_transaction();

    try {
        // --- IDEMPOTENCY CHECK using PayMongo Source ID ---
        // Any local row that already has paymongo_payment_id for this source means webhook has been processed.
        $checkStmt = $conn->prepare("SELECT id, paymongo_payment_id FROM payments WHERE paymongo_source_id = ? ORDER BY id DESC LIMIT 1");
        $checkStmt->bind_param('s', $sourceId);
        $checkStmt->execute();
        $alreadyProcessed = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();

        if ($alreadyProcessed && !empty($alreadyProcessed['paymongo_payment_id'])) {
            // If already processed, acknowledge the webhook and stop to prevent duplicates.
            error_log("PayMongo Webhook: Duplicate event for Source {$sourceId}. Already processed.");
            http_response_code(200);
            exit(json_encode(['status' => 'success', 'message' => 'Payment already processed.']));
        }

        // Resolve existing payment row first (preferred for create_gcash_payment flow).
        $existingPaymentId = 0;
        if ($metadataPaymentDbId > 0) {
            $existingByIdStmt = $conn->prepare("SELECT id FROM payments WHERE id = ? AND user_id = ? LIMIT 1");
            $existingByIdStmt->bind_param('ii', $metadataPaymentDbId, $userId);
            $existingByIdStmt->execute();
            $existingPaymentId = (int)($existingByIdStmt->get_result()->fetch_assoc()['id'] ?? 0);
            $existingByIdStmt->close();
        }
        if ($existingPaymentId <= 0 && !empty($sourceId)) {
            $existingBySourceStmt = $conn->prepare("SELECT id FROM payments WHERE paymongo_source_id = ? ORDER BY id DESC LIMIT 1");
            $existingBySourceStmt->bind_param('s', $sourceId);
            $existingBySourceStmt->execute();
            $existingPaymentId = (int)($existingBySourceStmt->get_result()->fetch_assoc()['id'] ?? 0);
            $existingBySourceStmt->close();
        }

        $paymentParams = [ // Create the actual Payment object from the chargeable Source.
            'data' => [
                'attributes' => [
                    'amount' => (int)($amount * 100),
                    'currency' => 'PHP',
                    'source' => [
                        'id' => $sourceId,
                        'type' => 'source'
                    ]
                ]
            ]
        ];

        $payment = $client->payments->create($paymentParams); // API call to PayMongo
        $paymentData = $payment->getData();
        $paymentId = $paymentData['id'];
        $paymentIntentId = $paymentData['attributes']['payment_intent_id'] ?? null;
        $newPaymentId = $existingPaymentId;

        if ($newPaymentId > 0) {
            $updatePaymentStmt = $conn->prepare("UPDATE payments SET payment_status = 'Pending Confirmation', paymongo_payment_id = ?, paymongo_intent_id = ?, paymongo_source_id = ?, plan_id_string = COALESCE(NULLIF(plan_id_string, ''), ?), gcash_reference = COALESCE(NULLIF(gcash_reference, ''), ?) WHERE id = ? AND user_id = ?");
            $updatePaymentStmt->bind_param('sssssii', $paymentId, $paymentIntentId, $sourceId, $planIdString, $gcashReference, $newPaymentId, $userId);
            $updatePaymentStmt->execute();
            $updatePaymentStmt->close();
        }

        if ($paymentType === 'membership') {
            // --- MEMBERSHIP LOGIC ---
            $stmt = $conn->prepare("SELECT duration_interval FROM plans WHERE plan_id_string = ?");
            $stmt->bind_param('s', $planIdString);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$result) throw new Exception('Plan not found.');
            $durationInterval = $result['duration_interval'];

            $startDate = new DateTime();
            $endDate = (clone $startDate)->add(new DateInterval($durationInterval));

            // 1. Ensure there is a payment row (legacy webhook fallback when not pre-created).
            if ($newPaymentId <= 0) {
                $stmt = $conn->prepare("INSERT INTO payments (user_id, plan_id_string, plan, amount, payment_status, payment_method, paymongo_payment_id, paymongo_intent_id, paymongo_source_id, gcash_reference) VALUES (?, ?, ?, ?, 'Pending Confirmation', 'GCash', ?, ?, ?, ?)");
                $stmt->bind_param('issdssss', $userId, $planIdString, $planName, $amount, $paymentId, $paymentIntentId, $sourceId, $gcashReference);
                $stmt->execute();
                $newPaymentId = $stmt->insert_id;
                $stmt->close();
            }

            // 2. Create membership record with 'pending' status only if none exists for this payment.
            $membershipCheckStmt = $conn->prepare("SELECT id FROM memberships WHERE payment_id = ? LIMIT 1");
            $membershipCheckStmt->bind_param('i', $newPaymentId);
            $membershipCheckStmt->execute();
            $membershipExists = $membershipCheckStmt->get_result()->fetch_assoc();
            $membershipCheckStmt->close();
            if (!$membershipExists) {
                $stmt = $conn->prepare("INSERT INTO memberships (user_id, plan, start_date, end_date, status, payment_id) VALUES (?, ?, ?, ?, 'pending', ?)");
                $stmt->bind_param('isssi', $userId, $planName, $startDate->format('Y-m-d'), $endDate->format('Y-m-d'), $newPaymentId);
                $stmt->execute();
                $stmt->close();
            }

            // 3. Notify customer about pending payment
            $notifMsg = "Your payment for '{$planName}' is being processed. Please wait for admin confirmation.";
            create_notification($conn, $userId, 'payment_pending', $notifMsg, 'Billing', 'hourglass_empty', ['plan' => $planName, 'payment_id' => $newPaymentId]);

        } elseif ($paymentType === 'booking') {
            // --- BOOKING LOGIC ---
            $planName = clean_input($metadata['plan_name'] ?? 'Coaching Session');
            $trainerId = (int)($metadata['trainer_id'] ?? 0);
            $bookingDate = clean_input($metadata['booking_date'] ?? '');
            $bookingTime = clean_input($metadata['booking_time'] ?? '');

            if ($trainerId <= 0 || empty($bookingDate) || empty($bookingTime)) {
                throw new Exception("Invalid booking metadata.");
            }

            // 1. Ensure there is a payment row (legacy webhook fallback when not pre-created).
            if ($newPaymentId <= 0) {
                $stmt = $conn->prepare("INSERT INTO payments (user_id, plan_id_string, plan, amount, payment_status, payment_method, paymongo_payment_id, paymongo_intent_id, paymongo_source_id, gcash_reference) VALUES (?, ?, ?, ?, 'Pending Confirmation', 'GCash', ?, ?, ?, ?)");
                $stmt->bind_param('issdssss', $userId, $planIdString, $planName, $amount, $paymentId, $paymentIntentId, $sourceId, $gcashReference);
                $stmt->execute();
                $newPaymentId = $stmt->insert_id;
                $stmt->close();
            }

            $bookingId = $metadataBookingId;

            if ($bookingId > 0) {
                $bookingUpdateStmt = $conn->prepare("UPDATE bookings SET payment_id = ? WHERE id = ? AND user_id = ?");
                $bookingUpdateStmt->bind_param('iii', $newPaymentId, $bookingId, $userId);
                $bookingUpdateStmt->execute();
                $bookingUpdateStmt->close();
            }

            // 2. Create booking record only for legacy flow when booking was not pre-created.
            if ($bookingId <= 0) {
                $stmt = $conn->prepare("INSERT INTO bookings (user_id, trainer_id, title, date, time, status, payment_id) VALUES (?, ?, ?, ?, ?, 'Pending', ?)");
                $stmt->bind_param('iisssi', $userId, $trainerId, $planName, $bookingDate, $bookingTime, $newPaymentId);
                $stmt->execute();
                $bookingId = $stmt->insert_id;
                $stmt->close();
            }

            // 3. Notify customer about pending payment
            $notifMsg = "Your booking for '{$planName}' on {$bookingDate} is awaiting confirmation. Please wait for the admin to confirm your payment.";
            create_notification($conn, $userId, 'booking_pending', $notifMsg, 'Bookings', 'hourglass_empty', ['booking_id' => $bookingId, 'payment_id' => $newPaymentId]);

            // 4. Notify trainer about pending booking
            $trainerUserQ = $conn->prepare("SELECT user_id FROM trainers WHERE id = ?");
            $trainerUserQ->bind_param('i', $trainerId);
            $trainerUserQ->execute();
            $trainerUserId = $trainerUserQ->get_result()->fetch_assoc()['user_id'] ?? 0;
            $trainerUserQ->close();

            if ($trainerUserId > 0) {
                $customerName = clean_input($metadata['customer_name'] ?? 'A customer');
                $trainerNotifMsg = "New pending booking from '{$customerName}' for '{$planName}' on {$bookingDate} at {$bookingTime}. Awaiting payment confirmation.";
                create_notification($conn, $trainerUserId, 'new_pending_booking', $trainerNotifMsg, 'Bookings', 'schedule', ['booking_id' => $bookingId, 'payment_id' => $newPaymentId]);
            }
        } else {
            throw new Exception("Unknown payment type: {$paymentType}");
        }

        // 4b. Notify the admin of the new successful payment.
        $userDetailsQ = $conn->prepare("SELECT fullname FROM users WHERE id = ?");
        $userDetailsQ->bind_param('i', $userId);
        $userDetailsQ->execute();
        $userDetails = $userDetailsQ->get_result()->fetch_assoc();
        $userDetailsQ->close();

        $adminNotifMsg = "'{$userDetails['fullname']}' has made a payment for '{$planName}' via PayMongo, awaiting confirmation.";
        notify_all_admins($conn, 'new_pending_payment', $adminNotifMsg, 'Billing', 'payments', ['user_id' => $userId, 'plan' => $planName, 'link' => 'billing', 'payment_id' => $newPaymentId]);

        $conn->commit(); // All database operations were successful, so commit the transaction.
        error_log("PayMongo Webhook: Successfully processed source.chargeable and created payment for Source {$sourceId}");
        http_response_code(200);
        exit(json_encode(['status' => 'success', 'message' => 'Payment processed']));

    } catch (Exception $e) {
        // If any step in the try block fails, roll back all database changes.
        $conn->rollback();
        error_log('PayMongo Webhook Error: ' . $e->getMessage() . ' | Payload: ' . substr($payload, 0, 500));
        http_response_code(500);
        exit(json_encode(['error' => 'Processing failed']));
    } finally {
        if (isset($conn) && $conn->thread_id) {
            $conn->close();
        }
    }
}

// === 3. Handle other events (like 'payment.paid') by simply acknowledging them. ===
// The main logic is in 'source.chargeable'. We listen for other events to be good citizens
// of the webhook ecosystem, but we don't need to act on them if our primary logic is sound.
if ($eventType === 'payment.paid') {
    http_response_code(200);
    exit(json_encode(['status' => 'success', 'message' => 'Payment confirmed']));
}

// Acknowledge any other events from PayMongo that we don't explicitly handle.
http_response_code(200);
exit(json_encode(['status' => 'success', 'message' => 'Event received']));