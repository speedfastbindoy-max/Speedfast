<?php
/**
 * Public, read-only checkout status endpoint.
 *
 * Returns only generic payment status. Bill, customer, amount, and provider
 * transaction details are never exposed here.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/payments/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['error' => 'method_not_allowed']);
    exit();
}

$reference = is_string($_GET['checkout'] ?? null) ? trim($_GET['checkout']) : '';
if ($reference === '' || strlen($reference) > 64 || !preg_match('/^[A-Za-z0-9_-]+$/', $reference)) {
    http_response_code(404);
    echo json_encode(['state' => 'unknown', 'label' => 'Unknown', 'message' => 'Payment status is unavailable.', 'terminal' => true]);
    exit();
}

sf_expire_stale_checkouts($conn);
$checkout = sf_checkout_find_by_reference($conn, $reference);

if (!$checkout) {
    http_response_code(404);
    echo json_encode(['state' => 'unknown', 'label' => 'Unknown', 'message' => 'Payment status is unavailable.', 'terminal' => true]);
    exit();
}

$meta = sf_checkout_status_meta((string) $checkout['status']);
echo json_encode([
    'state' => $meta['state'],
    'label' => $meta['label'],
    'message' => $meta['message'],
    'terminal' => $meta['terminal'],
]);
