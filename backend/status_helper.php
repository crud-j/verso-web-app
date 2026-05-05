<?php

declare(strict_types=1);

if (!function_exists('vs_sql_quote_list')) {
    function vs_sql_quote_list(array $values): string
    {
        $escaped = array_map(
            static fn(string $value): string => "'" . str_replace("'", "''", $value) . "'",
            $values
        );
        return implode(', ', $escaped);
    }
}

if (!function_exists('vs_payment_pending_like_statuses')) {
    function vs_payment_pending_like_statuses(): array
    {
        return ['Pending', 'Pending Confirmation', 'Processing'];
    }
}

if (!function_exists('vs_payment_reference_reusable_statuses')) {
    function vs_payment_reference_reusable_statuses(): array
    {
        return ['Failed', 'Refunded', 'Cancelled'];
    }
}

if (!function_exists('vs_payment_refund_blocked_statuses')) {
    function vs_payment_refund_blocked_statuses(): array
    {
        return ['Refunded', 'Cancelled'];
    }
}

if (!function_exists('vs_payment_allowed_update_statuses')) {
    function vs_payment_allowed_update_statuses(): array
    {
        return [
            'Pending',
            'Pending Confirmation',
            'Processing',
            'Completed',
            'Paid',
            'Failed',
            'Refunded',
            'Cancelled',
            'verification_failed',
            'pending_student_verification',
            'archived',
        ];
    }
}

if (!function_exists('vs_booking_active_slot_statuses')) {
    function vs_booking_active_slot_statuses(): array
    {
        return ['Pending', 'Pending Confirmation', 'Confirmed'];
    }
}

if (!function_exists('vs_booking_trainer_update_statuses')) {
    function vs_booking_trainer_update_statuses(): array
    {
        return ['Confirmed', 'Declined'];
    }
}

if (!function_exists('vs_normalize_payment_status')) {
    function vs_normalize_payment_status(string $status): ?string
    {
        $normalizedKey = strtolower(trim($status));
        $map = [];
        foreach (vs_payment_allowed_update_statuses() as $allowedStatus) {
            $map[strtolower($allowedStatus)] = $allowedStatus;
        }
        return $map[$normalizedKey] ?? null;
    }
}

if (!function_exists('vs_normalize_booking_status')) {
    function vs_normalize_booking_status(string $status): ?string
    {
        $normalizedKey = strtolower(trim($status));
        $map = [];
        foreach (vs_booking_trainer_update_statuses() as $allowedStatus) {
            $map[strtolower($allowedStatus)] = $allowedStatus;
        }
        return $map[$normalizedKey] ?? null;
    }
}

if (!function_exists('vs_is_paymongo_terminal_failure_status')) {
    function vs_is_paymongo_terminal_failure_status(?string $status): bool
    {
        $value = strtolower(trim((string)$status));
        return in_array($value, ['failed', 'cancelled', 'expired'], true);
    }
}
