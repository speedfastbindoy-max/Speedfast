<?php
/**
 * PayMongo Checkout adapter (v2 hosted Checkout Sessions).
 *
 * Docs: https://docs.paymongo.com/reference/create_checkout_sessions_2
 * Webhooks: https://docs.paymongo.com/docs/developer-tools-webhooks-events
 */
final class SFPayMongoGateway implements SFPaymentGateway
{
    /**
     * @param array<int, string> $paymentMethodTypes
     */
    public function __construct(
        private string $secretKey,
        private string $webhookSecret,
        private array $paymentMethodTypes = ['card', 'gcash', 'paymaya', 'qrph'],
        private string $apiBase = 'https://api.paymongo.com'
    ) {
        $this->apiBase = rtrim($this->apiBase, '/');
    }

    public function provider(): string
    {
        return 'paymongo';
    }

    public function label(): string
    {
        return 'PayMongo';
    }

    public function isConfigured(): bool
    {
        return $this->secretKey !== ''
            && $this->webhookSecret !== ''
            && $this->normalizedPaymentMethods() !== [];
    }

    public function createCheckout(array $checkout): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('PayMongo is not configured.');
        }

        $reference = trim((string) ($checkout['reference'] ?? ''));
        $amountCents = (int) ($checkout['amount_cents'] ?? 0);
        $currency = strtoupper((string) ($checkout['currency'] ?? 'PHP'));
        $description = trim((string) ($checkout['description'] ?? ''));

        if ($reference === '' || $amountCents <= 0) {
            throw new InvalidArgumentException('Invalid checkout details for PayMongo.');
        }

        $returnUrl = sf_app_url() . '/handlers/checkout_return.php'
            . '?provider=paymongo&checkout=' . rawurlencode($reference);

        $attributes = [
            'line_items' => [[
                'name' => $description !== '' ? $description : ('SpeedFast bill payment ' . $reference),
                'description' => 'SpeedFast Bindoy subscription payment',
                'amount' => $amountCents,
                'currency' => $currency,
                'quantity' => 1,
            ]],
            'payment_method_types' => $this->normalizedPaymentMethods(),
            'success_url' => $returnUrl,
            'cancel_url' => $returnUrl . '&cancelled=1',
            'description' => $description,
            'reference_number' => $reference,
            'metadata' => [
                'checkout_ref' => $reference,
            ],
            'send_email_receipt' => false,
            'show_description' => true,
            'show_line_items' => true,
        ];

        $email = trim((string) ($checkout['customer_email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $attributes['customer_email'] = $email;
            $attributes['send_email_receipt'] = true;
        }

        $payload = json_encode(['data' => ['attributes' => $attributes]], JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            throw new RuntimeException('Could not encode the PayMongo checkout request.');
        }

        $response = sf_http_request(
            'POST',
            $this->apiBase . '/v2/checkout_sessions',
            [
                sf_http_basic_auth($this->secretKey),
                'Content-Type: application/json',
            ],
            $payload
        );

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new RuntimeException('PayMongo checkout creation failed: ' . sf_http_error_detail($response));
        }

        $data = sf_http_json_decode($response['body'], 'PayMongo checkout creation');
        $session = is_array($data['data'] ?? null) ? $data['data'] : [];
        $sessionId = isset($session['id']) && is_string($session['id']) ? $session['id'] : '';
        $checkoutUrl = $session['attributes']['checkout_url'] ?? '';

        if ($sessionId === '' || !is_string($checkoutUrl) || $checkoutUrl === '') {
            throw new RuntimeException('PayMongo did not return a checkout URL.');
        }

        return [
            'session_id' => $sessionId,
            'checkout_url' => $checkoutUrl,
            // Hosted checkout sessions are given a conservative local expiry.
            'expires_at' => date('Y-m-d H:i:s', time() + 86400),
        ];
    }

    public function expireCheckout(string $sessionId): void
    {
        if (!$this->isConfigured() || $sessionId === '') {
            return;
        }

        $response = sf_http_request(
            'POST',
            $this->apiBase . '/v1/checkout_sessions/' . rawurlencode($sessionId) . '/expire',
            [
                sf_http_basic_auth($this->secretKey),
                'Content-Type: application/json',
            ],
            ''
        );

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new RuntimeException('PayMongo checkout expiry failed: ' . sf_http_error_detail($response));
        }
    }

    public function verifyWebhook(string $rawBody, array $headers): bool
    {
        if ($this->webhookSecret === '') {
            return false;
        }

        $header = $headers['paymongo-signature'] ?? $headers['Paymongo-Signature'] ?? '';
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
            } elseif (($pair[0] === 'te' || $pair[0] === 'li') && $pair[1] !== '') {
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
        $data = sf_http_json_decode($rawBody, 'PayMongo webhook');
        $event = is_array($data['data'] ?? null) ? $data['data'] : [];
        $attributes = is_array($event['attributes'] ?? null) ? $event['attributes'] : [];

        $eventId = isset($event['id']) && is_string($event['id']) ? $event['id'] : '';
        $eventName = isset($attributes['type']) && is_string($attributes['type']) ? $attributes['type'] : '';
        $resource = is_array($attributes['data'] ?? null) ? $attributes['data'] : [];

        $kind = 'ignored';
        if ($eventName === 'checkout_session.payment.paid') {
            $kind = 'paid';
        } elseif ($eventName === 'checkout_session.expired' || str_contains($eventName, 'checkout_session.expired')) {
            $kind = 'expired';
        } elseif ($eventName === 'payment.failed') {
            $kind = 'failed';
        }

        $session = $resource;
        $sessionAttributes = is_array($session['attributes'] ?? null) ? $session['attributes'] : [];

        $reference = null;
        if (isset($sessionAttributes['reference_number']) && is_string($sessionAttributes['reference_number'])) {
            $reference = $sessionAttributes['reference_number'];
        } elseif (isset($sessionAttributes['metadata']['checkout_ref']) && is_string($sessionAttributes['metadata']['checkout_ref'])) {
            $reference = $sessionAttributes['metadata']['checkout_ref'];
        }

        $payment = null;
        if (isset($sessionAttributes['payments']) && is_array($sessionAttributes['payments'])) {
            foreach ($sessionAttributes['payments'] as $candidate) {
                if (!is_array($candidate)) {
                    continue;
                }
                $payment = $candidate;
                if (($candidate['attributes']['status'] ?? '') === 'paid') {
                    break;
                }
            }
        }

        $paymentAttributes = is_array($payment['attributes'] ?? null) ? $payment['attributes'] : [];
        $intentAttributes = is_array($sessionAttributes['payment_intent']['attributes'] ?? null)
            ? $sessionAttributes['payment_intent']['attributes']
            : [];

        $amountCents = null;
        if (isset($paymentAttributes['amount']) && is_numeric($paymentAttributes['amount'])) {
            $amountCents = (int) $paymentAttributes['amount'];
        } elseif (isset($intentAttributes['amount']) && is_numeric($intentAttributes['amount'])) {
            $amountCents = (int) $intentAttributes['amount'];
        } elseif (isset($sessionAttributes['amount']) && is_numeric($sessionAttributes['amount'])) {
            $amountCents = (int) $sessionAttributes['amount'];
        } elseif ($eventName === 'payment.failed' && isset($sessionAttributes['amount']) && is_numeric($sessionAttributes['amount'])) {
            $amountCents = (int) $sessionAttributes['amount'];
        }

        $currency = null;
        foreach ([$paymentAttributes['currency'] ?? null, $intentAttributes['currency'] ?? null, $sessionAttributes['currency'] ?? null] as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                $currency = strtoupper($candidate);
                break;
            }
        }

        $transactionId = null;
        foreach ([$payment['id'] ?? null, $sessionAttributes['payment_intent']['id'] ?? null, $session['id'] ?? null] as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                $transactionId = $candidate;
                break;
            }
        }

        $paidAt = null;
        foreach ([$paymentAttributes['paid_at'] ?? null, $attributes['created_at'] ?? null] as $candidate) {
            if (is_numeric($candidate) && (int) $candidate > 0) {
                $paidAt = date('Y-m-d H:i:s', (int) $candidate);
                break;
            }
        }

        return [
            'event_id' => $eventId,
            'event_name' => $eventName,
            'kind' => $kind,
            'checkout_reference' => $reference,
            'session_id' => isset($session['id']) && is_string($session['id']) ? $session['id'] : null,
            'transaction_id' => $transactionId,
            'amount_cents' => $amountCents,
            'currency' => $currency,
            'paid_at' => $paidAt,
            'livemode' => isset($attributes['livemode']) ? (bool) $attributes['livemode'] : null,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function normalizedPaymentMethods(): array
    {
        $methods = [];
        foreach ($this->paymentMethodTypes as $method) {
            $method = strtolower(trim((string) $method));
            if ($method !== '' && preg_match('/^[a-z0-9_]+$/', $method)) {
                $methods[] = $method;
            }
        }
        return array_values(array_unique($methods));
    }
}
