<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config.php';

header('Content-Type: application/json; charset=utf-8');

$isCli = (PHP_SAPI === 'cli');

$allowedToken = trim((string)($_ENV['RECONCILE_JOB_TOKEN'] ?? ''));
if (!$isCli) {
    $providedToken = trim((string)($_GET['token'] ?? ($_SERVER['HTTP_X_RECONCILE_TOKEN'] ?? '')));
    if ($allowedToken === '' || !hash_equals($allowedToken, $providedToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit();
    }
}

function reconcile_json_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}

function reconcile_get_bool(string $key, bool $default): bool
{
    if (!isset($_GET[$key])) {
        return $default;
    }
    return filter_var($_GET[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
}

function reconcile_int(string $key, int $default): int
{
    if (!isset($_GET[$key])) {
        return $default;
    }
    $value = filter_var($_GET[$key], FILTER_VALIDATE_INT);
    return ($value !== false && $value > 0) ? $value : $default;
}

function reconcile_cli_bool(array $options, string $key, bool $default): bool
{
    if (!array_key_exists($key, $options)) {
        return $default;
    }
    $raw = $options[$key];
    if ($raw === false || $raw === null || $raw === '') {
        return true;
    }
    return filter_var((string)$raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
}

function reconcile_cli_int(array $options, string $key, int $default): int
{
    if (!array_key_exists($key, $options)) {
        return $default;
    }
    $value = filter_var($options[$key], FILTER_VALIDATE_INT);
    return ($value !== false && $value > 0) ? $value : $default;
}

function paymongo_get_resource(string $path): array
{
    $secretKey = trim((string)($_ENV['PAYMONGO_SECRET_KEY'] ?? ''));
    if ($secretKey === '') {
        return ['ok' => false, 'http_code' => 500, 'error' => 'PAYMONGO_SECRET_KEY is missing'];
    }

    $url = 'https://api.paymongo.com/v1/' . ltrim($path, '/');
    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Authorization: Basic ' . base64_encode($secretKey . ':'),
        ],
    ]);

    $raw = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'http_code' => 0, 'error' => $curlError !== '' ? $curlError : 'Unknown cURL error'];
    }

    $json = json_decode($raw, true);
    if (!is_array($json)) {
        return ['ok' => false, 'http_code' => $httpCode, 'error' => 'Invalid JSON from PayMongo'];
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        $detail = $json['errors'][0]['detail'] ?? ('HTTP ' . $httpCode);
        return ['ok' => false, 'http_code' => $httpCode, 'error' => $detail, 'body' => $json];
    }

    return ['ok' => true, 'http_code' => $httpCode, 'body' => $json];
}

function map_terminal_failure_status(?string $sourceStatus, ?string $paymentStatus): ?string
{
    $sourceStatus = strtolower((string)$sourceStatus);
    $paymentStatus = strtolower((string)$paymentStatus);

    if (vs_is_paymongo_terminal_failure_status($sourceStatus)) {
        return 'source_' . $sourceStatus;
    }
    if (vs_is_paymongo_terminal_failure_status($paymentStatus)) {
        return 'payment_' . $paymentStatus;
    }

    return null;
}

$defaultStaleMinutes = (int)($_ENV['PAYMENT_RECONCILE_STALE_MINUTES'] ?? 20);
$dryRun = true;
$limit = 200;
$staleMinutes = $defaultStaleMinutes;

if ($isCli) {
    $cliOptions = getopt('', ['dry-run::', 'limit::', 'stale-minutes::']);
    $dryRun = reconcile_cli_bool($cliOptions, 'dry-run', true);
    $limit = min(500, reconcile_cli_int($cliOptions, 'limit', 200));
    $staleMinutes = min(1440, reconcile_cli_int($cliOptions, 'stale-minutes', $defaultStaleMinutes));
} else {
    $dryRun = reconcile_get_bool('dry_run', true);
    $limit = min(500, reconcile_int('limit', 200));
    $staleMinutes = min(1440, reconcile_int('stale_minutes', $defaultStaleMinutes));
}

try {
    $conn = getDbConnection();
        $pendingStatusesSql = vs_sql_quote_list(vs_payment_pending_like_statuses());
    $query = "SELECT id, user_id, plan, amount, payment_status, paymongo_source_id, paymongo_payment_id, created_at
              FROM payments
              WHERE paymongo_source_id IS NOT NULL
                AND paymongo_source_id <> ''
                                AND payment_status IN ({$pendingStatusesSql})
                AND created_at <= (NOW() - INTERVAL ? MINUTE)
              ORDER BY created_at ASC
              LIMIT ?";

    $stmt = $conn->prepare($query);
    $stmt->bind_param('ii', $staleMinutes, $limit);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $summary = [
        'success' => true,
        'dry_run' => $dryRun,
        'stale_minutes' => $staleMinutes,
        'scanned' => count($rows),
        'updated_failed' => 0,
        'updated_metadata' => 0,
        'unchanged' => 0,
        'errors' => 0,
        'details' => [],
    ];

    foreach ($rows as $row) {
        $paymentId = (int)$row['id'];
        $sourceId = (string)($row['paymongo_source_id'] ?? '');
        $paymongoPaymentId = (string)($row['paymongo_payment_id'] ?? '');

        $sourceResp = paymongo_get_resource('sources/' . rawurlencode($sourceId));
        if (!$sourceResp['ok']) {
            $summary['errors']++;
            $summary['details'][] = [
                'payment_id' => $paymentId,
                'source_id' => $sourceId,
                'action' => 'error',
                'reason' => $sourceResp['error'] ?? 'source lookup failed',
            ];
            continue;
        }

        $sourceData = $sourceResp['body']['data'] ?? [];
        $sourceStatus = strtolower((string)($sourceData['attributes']['status'] ?? ''));

        $paymentStatus = null;
        if ($paymongoPaymentId !== '') {
            $payResp = paymongo_get_resource('payments/' . rawurlencode($paymongoPaymentId));
            if ($payResp['ok']) {
                $paymentData = $payResp['body']['data'] ?? [];
                $paymentStatus = strtolower((string)($paymentData['attributes']['status'] ?? ''));
            }
        }

        $failureReason = map_terminal_failure_status($sourceStatus, $paymentStatus);
        if ($failureReason !== null) {
            if (!$dryRun) {
                $failStmt = $conn->prepare("UPDATE payments SET payment_status = 'Failed' WHERE id = ? AND payment_status IN ({$pendingStatusesSql})");
                $failStmt->bind_param('i', $paymentId);
                $failStmt->execute();
                $failStmt->close();
            }

            $summary['updated_failed']++;
            $summary['details'][] = [
                'payment_id' => $paymentId,
                'source_id' => $sourceId,
                'action' => 'mark_failed',
                'source_status' => $sourceStatus,
                'payment_status' => $paymentStatus,
                'reason' => $failureReason,
            ];
            continue;
        }

        if ($paymongoPaymentId === '' && in_array($sourceStatus, ['paid', 'chargeable'], true)) {
            if (!$dryRun) {
                $metaStmt = $conn->prepare("UPDATE payments SET payment_status = 'Pending Confirmation' WHERE id = ? AND payment_status IN ('Pending', 'Processing')");
                $metaStmt->bind_param('i', $paymentId);
                $metaStmt->execute();
                $metaStmt->close();
            }

            $summary['updated_metadata']++;
            $summary['details'][] = [
                'payment_id' => $paymentId,
                'source_id' => $sourceId,
                'action' => 'normalize_pending_confirmation',
                'source_status' => $sourceStatus,
                'payment_status' => $paymentStatus,
            ];
            continue;
        }

        $summary['unchanged']++;
        $summary['details'][] = [
            'payment_id' => $paymentId,
            'source_id' => $sourceId,
            'action' => 'no_change',
            'source_status' => $sourceStatus,
            'payment_status' => $paymentStatus,
        ];
    }

    if (!$dryRun) {
        $summary['details'] = array_slice($summary['details'], 0, 100);
    }

    $conn->close();
    reconcile_json_response($summary);
} catch (Throwable $e) {
    error_log('Payment reconcile error: ' . $e->getMessage());
    reconcile_json_response([
        'success' => false,
        'error' => 'Reconciliation failed',
        'message' => APP_DEBUG ? $e->getMessage() : 'Internal error',
    ], 500);
}
