<?php
/**
 * Xendit Payment Sessions adapter (hosted Payment Link mode).
 *
 * Docs: https://docs.xendit.co/apidocs/create-session
 * Webhooks: https://docs.xendit.co/apidocs/webhook-notification-sent-defined-webhook-url-updates-payment-session
 *
 * Xendit's session amount accepts a number whose decimal behaviour depends on
 * the currency. Set SF_XENDIT_AMOUNT_UNIT to "minor" (cents) or "major"
 * (pesos) after confirming the behaviour in the Xendit sandbox. The provider
 * is intentionally not offered until this is set.
 */
final class SFXenditGateway implements SFPaymentGateway
{
    public function __construct(
        private string $secretKey,
        private string $callbackToken,
        private string $amountUnit,
        private string $apiBase = 'https://api.xendit.co'
    ) {
        $this->apiBase = rtrim($this->apiBase, '/');
        $this->amountUnit = strtolower(trim($this->amountUnit));
    }

    public function provider(): string
    {
        return 'xendit';
    }

    public function label(): string
    {
        return 'Xendit';
    }

    public function isConfigured(): bool
    {
        return $this->secretKey !== ''
            && $this->callbackToken !== ''
            && in_array($this->amountUnit, ['minor', 'major'], true);
    }

    public function createCheckout(array $checkout): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Xendit is not configured.');
        }

        $reference = trim((string) ($checkout['reference'] ?? ''));
        $amountCents = (int) ($checkout['amount_cents'] ?? 0);
        $currency = strtoupper((string) ($checkout['currency'] ?? 'PHP'));
        $description = trim((string) ($checkout['description'] ?? ''));

        if ($reference === '' || $amountCents <= 0) {
            throw new InvalidArgumentException('Invalid checkout details for Xendit.');
        }

        $returnUrl = sf_app_url() . '/handlers/checkout_return.php'
            . '?provider=xendit&checkout=' . rawurlencode($reference);
        $expiresAt = gmdate('Y-m-d\TH:i:s\Z', time() + 86400);

        $payload = [
            'reference_id' => $reference,
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'amount' => $this->toGatewayAmount($amountCents),
            'currency' => $currency,
            'country' => 'PH',
            'description' => $description !== '' ? $description : ('SpeedFast bill payment ' . $reference),
            'success_return_url' => $returnUrl,
            'cancel_return_url' => $returnUrl . '&cancelled=1',
            'expires_at' => $expiresAt,
            'metadata' => [
                'checkout_ref' => $reference,
            ],
        ];

        $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw new RuntimeException('Could not encode the Xendit checkout request.');
        }

        $response = sf_http_request(
            'POST',
            $this->apiBase . '/sessions',
            [
                sf_http_basic_auth($this->secretKey),
                'Content-Type: application/json',
            ],
            $encoded
        );

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new RuntimeException('Xendit checkout creation failed: ' . sf_http_error_detail($response));
        }

        $data = sf_http_json_decode($response['body'], 'Xendit checkout creation');
        $sessionId = isset($data['payment_session_id']) && is_string($data['payment_session_id'])
            ? $data['payment_session_id']
            : '';
        $checkoutUrl = $data['payment_link_url'] ?? '';

        if ($sessionId === '' || !is_string($checkoutUrl) || $checkoutUrl === '') {
            throw new RuntimeException('Xendit did not return a payment link URL.');
        }

        $expiry = $expiresAt;
        if (isset($data['expires_at']) && is_string($data['expires_at'])) {
            $timestamp = strtotime($data['expires_at']);
            if ($timestamp !== false) {
                $expiry = date('Y-m-d H:i:s', $timestamp);
            }
        }

        return [
            'session_id' => $sessionId,
            'checkout_url' => $checkoutUrl,
            'expires_at' => $expiry,
        ];
    }

    public function expireCheckout(string $sessionId): void
    {
        if (!$this->isConfigured() || $sessionId === '') {
            return;
        }

        $response = sf_http_request(
            'POST',
            $this->apiBase . '/sessions/' . rawurlencode($sessionId) . '/cancel',
            [
                sf_http_basic_auth($this->secretKey),
                'Content-Type: application/json',
            ],
            '{}'
        );

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new RuntimeException('Xendit session cancellation failed: ' . sf_http_error_detail($response));
        }
    }

    public function verifyWebhook(string $rawBody, array $headers): bool
    {
        if ($this->callbackToken === '') {
            return false;
        }

        $token = $headers['x-callback-token'] ?? $headers['X-Callback-Token'] ?? '';
        if (is_string($token) && $token !== '' && hash_equals($this->callbackToken, $token)) {
            return true;
        }

        // Some Xendit webhook configurations use Basic auth instead of the
        // callback token header. Accept it only when the token matches.
        $authorization = $headers['authorization'] ?? $headers['Authorization'] ?? '';
        if (is_string($authorization) && str_starts_with($authorization, 'Basic ')) {
            $decoded = base64_decode(substr($authorization, 6), true);
            if ($decoded !== false) {
                $username = explode(':', $decoded, 2)[0];
                if (hash_equals($this->callbackToken, $username)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function parseWebhook(string $rawBody, array $headers): array
    {
        $data = sf_http_json_decode($rawBody, 'Xendit webhook');
        $eventName = isset($data['event']) && is_string($data['event']) ? $data['event'] : '';
        $session = is_array($data['data'] ?? null) ? $data['data'] : [];
        $status = isset($session['status']) && is_string($session['status'])
            ? strtoupper($session['status'])
            : '';

        $kind = 'ignored';
        if ($status === 'COMPLETED' || $eventName === 'payment_session.completed') {
            $kind = $status === 'COMPLETED' ? 'paid' : 'ignored';
        } elseif ($eventName === 'payment_session.expired' || $status === 'EXPIRED' || $status === 'CANCELED') {
            $kind = 'expired';
        }

        $sessionId = isset($session['payment_session_id']) && is_string($session['payment_session_id'])
            ? $session['payment_session_id']
            : '';
        $updated = isset($session['updated']) && is_string($session['updated']) ? $session['updated'] : '';
        $eventId = $sessionId !== ''
            ? 'xendit_' . hash('sha256', $eventName . '|' . $sessionId . '|' . $updated . '|' . $status)
            : '';

        $amountCents = null;
        if (isset($session['amount']) && is_numeric($session['amount'])) {
            $amountCents = $this->fromGatewayAmount($session['amount']);
        }

        $currency = null;
        if (isset($session['currency']) && is_string($session['currency']) && $session['currency'] !== '') {
            $currency = strtoupper($session['currency']);
        }

        $paidAt = null;
        foreach ([$session['updated'] ?? null, $data['created'] ?? null] as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                $timestamp = strtotime($candidate);
                if ($timestamp !== false) {
                    $paidAt = date('Y-m-d H:i:s', $timestamp);
                    break;
                }
            }
        }

        $transactionId = null;
        if (isset($session['payment_id']) && is_string($session['payment_id']) && $session['payment_id'] !== '') {
            $transactionId = $session['payment_id'];
        } elseif ($sessionId !== '') {
            $transactionId = $sessionId;
        }

        return [
            'event_id' => $eventId,
            'event_name' => $eventName,
            'kind' => $kind,
            'checkout_reference' => isset($session['reference_id']) && is_string($session['reference_id'])
                ? $session['reference_id']
                : null,
            'session_id' => $sessionId !== '' ? $sessionId : null,
            'transaction_id' => $transactionId,
            'amount_cents' => $amountCents,
            'currency' => $currency,
            'paid_at' => $paidAt,
            'livemode' => null,
        ];
    }

    /**
     * Convert our internal integer cents into the configured Xendit unit.
     */
    private function toGatewayAmount(int $amountCents): int|float
    {
        return $this->amountUnit === 'major' ? round($amountCents / 100, 2) : $amountCents;
    }

    /**
     * Convert a Xendit amount into our internal integer cents.
     */
    private function fromGatewayAmount(mixed $amount): int
    {
        $amount = (float) $amount;
        return $this->amountUnit === 'major'
            ? (int) round($amount * 100)
            : (int) round($amount);
    }
}
