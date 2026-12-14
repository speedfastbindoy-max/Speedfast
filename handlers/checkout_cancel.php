<?php
/**
 * Cancel an unpaid online checkout link.
 *
 * The remote gateway is asked to expire the link first (best effort), then the
 * local record is marked cancelled. Late payments are still recorded by the
 * webhook, so a cancellation never discards money.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/csrf.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['Admin', 'Cashier'], true)) {
    http_response_code(403);
    exit('Unauthorized');
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/payments/bootstrap.php';

$redirect = '/SPEEDFAST/modules/payments/checkouts.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

if (!isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !is_string($_POST['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    $_SESSION['error_msg'] = 'Your session security token expired. Please try again.';
    header("Location: {$redirect}");
    exit();
}

$checkoutId = filter_input(INPUT_POST, 'checkout_id', FILTER_VALIDATE_INT);
$userId = (int) $_SESSION['user_id'];

if (!$checkoutId || $checkoutId < 1) {
    $_SESSION['error_msg'] = 'Choose a payment link to cancel.';
    header("Location: {$redirect}");
    exit();
}

$stmt = $conn->prepare('SELECT * FROM online_checkouts WHERE checkout_id = ? LIMIT 1');
$stmt->bind_param('i', $checkoutId);
$stmt->execute();
$checkout = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$checkout) {
    $_SESSION['error_msg'] = 'That payment link could not be found.';
    header("Location: {$redirect}");
    exit();
}

if (!in_array($checkout['status'], ['pending', 'failed'], true)) {
    $_SESSION['error_msg'] = 'Only unpaid payment links can be cancelled.';
    header("Location: {$redirect}");
    exit();
}

$remoteNote = '';
$sessionId = trim((string) ($checkout['provider_session_id'] ?? ''));
if ($sessionId !== '') {
    try {
        $gateway = sf_gateway((string) $checkout['provider']);
        $gateway->expireCheckout($sessionId);
    } catch (Throwable $e) {
        $remoteNote = ' Remote expiry could not be confirmed: ' . sf_payment_text($e->getMessage(), 200);
        error_log('[RaySirPay checkout cancel] ' . $e->getMessage());
    }
}

$now = date('Y-m-d H:i:s');
$reason = sf_payment_text('Cancelled by staff.' . $remoteNote, 500);
$status = 'cancelled';
$stmt = $conn->prepare(
    "UPDATE online_checkouts
     SET status = ?, failure_reason = ?, updated_at = ?
     WHERE checkout_id = ? AND status IN ('pending', 'failed')"
);
$stmt->bind_param('sssi', $status, $reason, $now, $checkoutId);
$stmt->execute();
$changed = $stmt->affected_rows;
$stmt->close();

if ($changed < 1) {
    $_SESSION['error_msg'] = 'This payment link has already moved to another status. Refresh the page to review it.';
    header("Location: {$redirect}");
    exit();
}

try {
    $details = sprintf(
        'Checkout %s; bill #%d; provider %s; cancelled by staff',
        $checkout['reference_no'],
        (int) $checkout['bill_id'],
        $checkout['provider']
    );
    $action = 'CHECKOUT_CANCEL';
    $stmt = $conn->prepare('INSERT INTO audit_log (user_id, action, details, log_time) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('isss', $userId, $action, $details, $now);
    $stmt->execute();
    $stmt->close();
} catch (Throwable $auditError) {
    error_log('[RaySirPay checkout audit] ' . $auditError->getMessage());
}

$_SESSION['success_msg'] = 'Payment link cancelled.';
header("Location: {$redirect}");
exit();
