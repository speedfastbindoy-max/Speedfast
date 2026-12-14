<?php
/**
 * Gateway webhook endpoint.
 *
 * URL: /SPEEDFAST/handlers/payment_webhook.php?provider=stripe|paymongo|xendit
 *
 * Provider signatures are verified before any payload is trusted. Payment
 * events are recorded idempotently and the shared payment service keeps the
 * bill, receipt, checkout, and audit log in sync.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/payments/bootstrap.php';

/**
 * @return array<string, string> Lowercase header names.
 */
function sf_webhook_headers(): array
{
    $headers = [];

    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $headers[strtolower($name)] = trim($value);
            }
        }
    }

    foreach ($_SERVER as $key => $value) {
        if (!is_string($value)) {
            continue;
        }
        if (str_starts_with($key, 'HTTP_')) {
            $name = strtolower(str_replace('_', '-', substr($key, 5)));
            if ($name !== '') {
                $headers[$name] = trim($value);
            }
        } elseif ($key === 'CONTENT_TYPE') {
            $headers['content-type'] = trim($value);
        } elseif ($key === 'CONTENT_LENGTH') {
            $headers['content-length'] = trim($value);
        }
    }

    return $headers;
}

/**
 * @return never
 */
function sf_webhook_respond(int $status, string $result): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['received' => $status >= 200 && $status < 300, 'result' => $result]);
    exit();
}

$provider = is_string($_GET['provider'] ?? null) ? strtolower(trim($_GET['provider'])) : '';
if ($provider === '') {
    sf_webhook_respond(404, 'unknown_provider');
}

try {
    $gateway = sf_gateway($provider);
} catch (Throwable $e) {
    sf_webhook_respond(404, 'unknown_provider');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    sf_webhook_respond(405, 'method_not_allowed');
}

if (!$gateway->isConfigured()) {
    error_log('[RaySirPay webhook] Provider is not fully configured: ' . $provider);
    sf_webhook_respond(503, 'provider_not_configured');
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false || $rawBody === '') {
    sf_webhook_respond(400, 'empty_payload');
}

$headers = sf_webhook_headers();
if (!$gateway->verifyWebhook($rawBody, $headers)) {
    error_log('[RaySirPay webhook] Rejected an unverified ' . $provider . ' webhook.');
    sf_webhook_respond(400, 'invalid_signature');
}

try {
    $event = $gateway->parseWebhook($rawBody, $headers);
    $result = sf_process_payment_event($conn, $provider, $event, $rawBody);
    sf_webhook_respond((int) $result['http_status'], (string) $result['result']);
} catch (Throwable $e) {
    error_log('[RaySirPay webhook] ' . $provider . ': ' . $e->getMessage());
    sf_webhook_respond(500, 'processing_error');
}
