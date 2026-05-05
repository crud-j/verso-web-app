<?php

declare(strict_types=1);

// Load the main configuration file to make environment variables available.
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../vendor/autoload.php'; // Point to root/vendor if needed

class PayMongoHelper {
    /**
     * Verify the webhook signature from PayMongo.
     *
     * @param string $payload
     * @param string $signatureHeader
     * @return bool
     */
    public static function verifyWebhookSignature(string $payload, string $signatureHeader): bool {
        $secretKey = WEBHOOKS_SECRET_KEY;
        if (empty($secretKey)) {
            error_log('Webhook secret key is not configured.');
            return false;
        }

        if (trim($signatureHeader) === '') {
            return false;
        }

        // Parse the signature header
        $signatures = [];
        foreach (explode(',', $signatureHeader) as $part) {
            if (strpos($part, '=') === false) {
                continue;
            }
            list($key, $value) = explode('=', trim($part), 2);
            $signatures[$key] = $value;
        }

        $timestamp = $signatures['t'] ?? '';
        $testSig = $signatures['v0'] ?? ''; // Assuming test mode webhook

        if (empty($timestamp) || empty($testSig)) {
            return false;
        }

        // Compute expected signature
        $signedPayload = $timestamp . '.' . $payload;
        $expectedSig = hash_hmac('sha256', $signedPayload, $secretKey);

        // Compare signatures securely
        return hash_equals($expectedSig, $testSig);
    }

    /**
     * Create a PayMongo Source for GCash payments.
     *
     * @param float $amount The amount to be paid.
     * @param array $metadata Additional data to store with the payment.
     * @param string $returnUrl The URL to redirect to after payment.
     * @param array $billingInfo Customer's billing information.
     * @return array The created source data from PayMongo, including checkout_url.
     * @throws Exception
     */

public static function createQrphSource(float $amount, array $metadata, array $billingInfo): array
{
    $client = get_paymongo_client();
    if (!$client) {
        throw new Exception('PayMongo client not initialized.');
    }

    $amountInCentavos = (int) round($amount * 100);

    $params = [
        'type' => 'qrph',
        'amount' => $amountInCentavos,
        'currency' => 'PHP',
        'billing' => $billingInfo,
        'metadata' => $metadata,
    ];

    try {
        $source = $client->sources->create($params);
        $qrCode = $source->attributes->qr_code ?? null; // Base64 encoded PNG

        if ($qrCode) {
            return ['success' => true, 'qr_code' => $qrCode, 'source_id' => $source->id];
        }
        throw new Exception('QR code not found in PayMongo response.');
    } catch (\Paymongo\Exceptions\ApiErrorException $e) {
        $errorMessage = $e->getMessage();
        error_log('PayMongo QRPH API Error: ' . $errorMessage);
        return ['success' => false, 'error' => 'PayMongo API Error: ' . $errorMessage];
    } catch (\Exception $e) {
        error_log('PayMongo QRPH Creation Error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Failed to create QRPH source: ' . $e->getMessage()];
    }
}


   public static function createGcashSource(float $amount, array $metadata, string $returnUrl, array $billingInfo): array
{
    $client = get_paymongo_client();
    if (!$client) {
        throw new Exception('PayMongo client not initialized.');
    }

    // PayMongo requires the amount in centavos.
    $amountInCentavos = (int) round($amount * 100);

    // Pass attributes directly (SDK wraps in 'data.attributes')
    $params = [
        'type' => 'gcash',
        'amount' => $amountInCentavos,
        'currency' => 'PHP',
        'redirect' => [
            'success' => $returnUrl . '?payment_status=success',
            'failed' => $returnUrl . '?payment_status=failed',
        ],
        'billing' => $billingInfo,
        'metadata' => $metadata,
    ];

    try {
        $source = $client->sources->create($params);

        // FIX: Use object access (->) instead of array (new SDK structure)
        $checkoutUrl = $source->redirect->checkout_url ?? null;

        if ($checkoutUrl) {
            return ['success' => true, 'checkout_url' => $checkoutUrl, 'source_id' => $source->id ?? null];
        }
        throw new Exception('Checkout URL not found in PayMongo response.');
    } catch (\Paymongo\Exceptions\ApiErrorException $e) {
        $errorMessage = $e->getMessage();
        $errorDetails = $e->getResponseJson();
        error_log('PayMongo API Error: ' . $errorMessage . ' Details: ' . json_encode($errorDetails));
        return ['success' => false, 'error' => 'PayMongo API Error: ' . $errorMessage . ' (Code: ' . $e->getCode() . ')'];
    } catch (\Exception $e) {
        $exceptionDetails = var_export($e, true);
        error_log('PayMongo Source Creation General Error: ' . $e->getMessage() . ' Full Exception: ' . $exceptionDetails);
        return ['success' => false, 'error' => 'Failed to create GCash source: ' . $e->getMessage()];
    }
}

    /**
     * Create a PayMongo Payment from a Source.
     * This is called by the webhook when a source is chargeable.
     *
     * @param string $sourceId The ID of the chargeable source (e.g., 'src_...').
     * @param float $amount The amount to charge.
     * @param string $description A description for the payment.
     * @return array The created payment data from PayMongo.
     * @throws Exception
     */
    public static function createPaymentFromSource(string $sourceId, float $amount, string $description): array
    {
        $client = get_paymongo_client();
        if (!$client) {
            throw new Exception('PayMongo client not initialized.');
        }

        $amountInCentavos = (int) round($amount * 100);

        $params = [
            'data' => [
                'attributes' => [
                    'amount' => $amountInCentavos,
                    'source' => [
                        'id' => $sourceId,
                        'type' => 'source',
                    ],
                    'currency' => 'PHP',
                    'description' => $description,
                ],
            ],
        ];

        // The SDK handles the structure, so we pass the attributes directly.
        return $client->payments->create($params['data']['attributes'])->getData();
    }

    /**
     * Create a refund for a given payment.
     *
     * @param string $paymentId The PayMongo Payment ID (e.g., 'pay_...').
     * @param float $amount The amount to refund.
     * @param string $reason The reason for the refund (e.g., 'customer_request').
     * @return array The refund data from PayMongo.
     * @throws Exception
     */
    public static function createRefund(string $paymentId, float $amount, string $reason): array
    {
        $client = get_paymongo_client();
        if (!$client) {
            throw new Exception('PayMongo client not initialized.');
        }

        $params = [
            'data' => [
                'attributes' => [
                    'amount' => (int) round($amount * 100), // Amount in centavos
                    'payment_id' => $paymentId,
                    'reason' => $reason,
                ],
            ],
        ];

        return $client->refunds->create($params)->getData();
    }
}
