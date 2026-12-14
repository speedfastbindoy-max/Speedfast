<?php
/**
 * Stripe Checkout adapter (hosted Checkout Sessions).
 *
 * Docs: https://docs.stripe.com/payments/checkout
 * Webhook signatures: https://docs.stripe.com/webhooks/signature
 */
final class SFStripeGateway implements SFPaymentGateway
{
    public function __construct(
        private string $secretKey,
        private string $webhookSecret,
        private string $apiBase = 'https://api.stripe.com'
    ) {
        $this->apiBase = rtrim($this->apiBase, '/');
    }

    public function provider(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return 'Stripe';
    }

    public function isConfigured(): bool
    {
        return $this->secretKey !== '' && $this->webhookSecret !== '';
    }

    public function createCheckout(array $checkout): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Stripe is not configured.');
        }

        $reference = trim((string) ($checkout['reference'] ?? ''));
        $amountCents = (int) ($checkout['amount_cents'] ?? 0);
        $currency = strtolower((string) ($checkout['currency'] ?? 'PHP'));

        if ($reference === '' || $amountCents <= 0) {
            throw new InvalidArgumentException('Invalid checkout details for Stripe.');
        }

        $returnUrl = sf_app_url() . '/handlers/checkout_return.php'
            . '?provider=stripe&checkout=' . rawurlencode($reference);

        $expiresAt = time() + 3600;
        $payload = [
            'mode' => 'payment',
            'success_url' => $returnUrl,
            'cancel_url' => $returnUrl . '&cancelled=1',
            'client_reference_id' => $reference,
            'expires_at' => $expiresAt,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => $currency,
                    'unit_amount' => $amountCents,
                    'product_data' => [
                        'name' => (string) ($checkout['description'] ?? ('SpeedFast bill payment ' . $reference)),
                    ],
                ],
            ]],
            'metadata' => [
                'checkout_ref' => $reference,
            ],
            'payment_intent_data' => [
                'metadata' => [
                    'checkout_ref' => $reference,
                ],
            ],
        ];

        $email = trim((string) ($checkout['customer_email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $payload['customer_email'] = $email;
        }

        $response = sf_http_request(
            'POST',
            $this->apiBase . '/v1/checkout/sessions',
            [
                'Authorization: Bearer ' . $this->secretKey,
                'Content-Type: application/x-www-form-urlencoded',
                'Idempotency-Key: sf-checkout-' . $reference,
            ],
            http_build_query($payload, '', '&', PHP_QUERY_RFC3986)
        );

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new RuntimeException('Stripe checkout creation failed: ' . sf_http_error_detail($response));
        }

        $data = sf_http_json_decode($response['body'], 'Stripe checkout creation');
        if (empty($data['id']) || empty($data['url'])) {
            throw new RuntimeException('Stripe did not return a checkout URL.');
        }

        $gatewayExpiry = isset($data['expires_at']) ? (int) $data['expires_at'] : $expiresAt;

        return [
            'session_id' => (string) $data['id'],
            'checkout_url' => (string) $data['url'],
            'expires_at' => date('Y-m-d H:i:s', $gatewayExpiry),
        ];
    }

    public function expireCheckout(string $sessionId): void
    {
        if (!$this->isConfigured() || $sessionId === '') {
            return;
        }

        $response = sf_http_request(
            'POST',
            $this->apiBase . '/v1/checkout/sessions/' . rawurlencode($sessionId) . '/expire',
            [
                'Authorization: Bearer ' . $this->secretKey,
                'Content-Type: application/x-www-form-urlencoded',
            ],
            ''
        );

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new RuntimeException('Stripe checkout expiry failed: ' . sf_http_error_detail($response));
        }
    }

    public function verifyWebhook(string $rawBody, array $headers): bool
    {
        if ($this->webhookSecret === '') {
            return false;
        }

        $header = $headers['stripe-signature'] ?? $headers['Stripe-Signature'] ?? '';
        if (!is_string($header) || $header === '') {
            return false;
        }

        $timestamp = 0;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) {
                continue;
            }
            if ($pair[0] === 't') {
                $timestamp = (int) $pair[1];
            } elseif ($pair[0] === 'v1') {
                $signatures[] = $pair[1];
            }
        }

        if ($timestamp <= 0 || abs(time() - $timestamp) > 300 || $signatures === []) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $this->webhookSecret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    public function parseWebhook(string $rawBody, array $headers): array
    {
        $data = sf_http_json_decode($rawBody, 'Stripe webhook');
        $eventName = (string) ($data['type'] ?? '');
        $eventId = (string) ($data['id'] ?? '');
        $object = is_array($data['data']['object'] ?? null) ? $data['data']['object'] : [];

        $kind = 'ignored';
        if ($eventName === 'checkout.session.completed') {
            $kind = (($object['payment_status'] ?? '') === 'paid') ? 'paid' : 'ignored';
        } elseif ($eventName === 'checkout.session.async_payment_succeeded') {
            $kind = 'paid';
        } elseif ($eventName === 'checkout.session.async_payment_failed') {
            $kind = 'failed';
        } elseif ($eventName === 'checkout.session.expired') {
            $kind = 'expired';
        }

        $reference = null;
        if (isset($object['metadata']['checkout_ref']) && is_string($object['metadata']['checkout_ref'])) {
            $reference = $object['metadata']['checkout_ref'];
        } elseif (isset($object['client_reference_id']) && is_string($object['client_reference_id'])) {
            $reference = $object['client_reference_id'];
        }

        $transactionId = $object['payment_intent'] ?? null;
        if (is_array($transactionId)) {
            $transactionId = $transactionId['id'] ?? null;
        }
        if (!is_string($transactionId) || $transactionId === '') {
            $transactionId = isset($object['id']) && is_string($object['id']) ? $object['id'] : null;
        }

        $amountCents = isset($object['amount_total']) ? (int) $object['amount_total'] : null;
        $currency = isset($object['currency']) && is_string($object['currency'])
            ? strtoupper($object['currency'])
            : null;

        $paidAt = null;
        if (isset($data['created']) && is_numeric($data['created'])) {
            $paidAt = date('Y-m-d H:i:s', (int) $data['created']);
        }

        return [
            'event_id' => $eventId,
            'event_name' => $eventName,
            'kind' => $kind,
            'checkout_reference' => $reference,
            'session_id' => isset($object['id']) && is_string($object['id']) ? $object['id'] : null,
            'transaction_id' => $transactionId,
            'amount_cents' => $amountCents,
            'currency' => $currency,
            'paid_at' => $paidAt,
            'livemode' => isset($data['livemode']) ? (bool) $data['livemode'] : null,
        ];
    }
}
