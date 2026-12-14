<?php
/**
 * Create a hosted online-checkout link for an existing bill.
 *
 * Staff-only, CSRF-protected, and additive to the manual cashiering flow.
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

$billId = filter_input(INPUT_POST, 'bill_id', FILTER_VALIDATE_INT);
$provider = is_string($_POST['provider'] ?? null) ? strtolower(trim($_POST['provider'])) : '';
$amountRaw = is_string($_POST['amount'] ?? null) ? trim($_POST['amount']) : '';
$userId = (int) $_SESSION['user_id'];

if (!$billId || $billId < 1 || $provider === '') {
    $_SESSION['error_msg'] = 'Choose a bill and an online payment provider.';
    header("Location: {$redirect}");
    exit();
}

$billStatement = $conn->prepare(
    'SELECT
        b.bill_id,
        b.total_amount,
        a.account_number,
        c.full_name,
        c.email,
        s.service_name,
        GREATEST(b.total_amount - COALESCE((
            SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id
        ), 0), 0) AS remaining_balance
     FROM bills b
     INNER JOIN accounts a ON b.account_id = a.account_id
     INNER JOIN customers c ON a.customer_id = c.customer_id
     INNER JOIN services s ON a.service_id = s.service_id
     WHERE b.bill_id = ?
     LIMIT 1'
);
$billStatement->bind_param('i', $billId);
$billStatement->execute();
$bill = $billStatement->get_result()->fetch_assoc();
$billStatement->close();

if (!$bill) {
    $_SESSION['error_msg'] = 'That bill could not be found.';
    header("Location: {$redirect}");
    exit();
}

$balanceCents = sf_payment_cents($bill['remaining_balance'] ?? 0);
if ($balanceCents <= 0) {
    $_SESSION['error_msg'] = 'This bill is already fully paid. No online payment link is needed.';
    header("Location: {$redirect}");
    exit();
}

if ($amountRaw === '') {
    $amountCents = $balanceCents;
} elseif (preg_match('/^\d+(?:\.\d{1,2})?$/', $amountRaw)) {
    $amountCents = sf_payment_cents($amountRaw);
} else {
    $_SESSION['error_msg'] = 'Enter a valid amount with at most two decimal places.';
    header("Location: {$redirect}");
    exit();
}

if ($amountCents <= 0) {
    $_SESSION['error_msg'] = 'The online payment amount must be greater than zero.';
    header("Location: {$redirect}");
    exit();
}
if ($amountCents > $balanceCents) {
    $_SESSION['error_msg'] = 'The online payment amount cannot exceed the outstanding balance of ₱'
        . number_format($balanceCents / 100, 2) . '.';
    header("Location: {$redirect}");
    exit();
}

try {
    $gateway = sf_gateway($provider);
} catch (Throwable $e) {
    $_SESSION['error_msg'] = 'That online payment provider is not available.';
    header("Location: {$redirect}");
    exit();
}

if (!$gateway->isConfigured()) {
    $_SESSION['error_msg'] = $gateway->label() . ' is not configured yet. Add its API and webhook credentials to .env.';
    header("Location: {$redirect}");
    exit();
}

$now = date('Y-m-d H:i:s');
$amount = number_format($amountCents / 100, 2, '.', '');
$checkoutId = 0;
$reference = '';

for ($attempt = 0; $attempt < 5; $attempt++) {
    $reference = 'SF-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));

    try {
        $stmt = $conn->prepare(
            "INSERT INTO online_checkouts
                (bill_id, provider, reference_no, amount, currency, status, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, 'PHP', 'pending', ?, ?, ?)"
        );
        $stmt->bind_param('issdiss', $billId, $provider, $reference, $amount, $userId, $now, $now);
        $stmt->execute();
        $checkoutId = (int) $conn->insert_id;
        $stmt->close();
        break;
    } catch (mysqli_sql_exception $e) {
        if ((int) $e->getCode() !== 1062 || $attempt === 4) {
            throw $e;
        }
    }
}

if ($checkoutId < 1) {
    throw new RuntimeException('Could not reserve a unique checkout reference.');
}

$description = 'SpeedFast bill #' . $billId
    . ' · ' . ($bill['service_name'] ?? 'Internet service')
    . ' · ' . ($bill['account_number'] ?? ('Account ' . $billId));
$description = sf_payment_text(preg_replace('/\s+/', ' ', $description) ?? $description, 120);

$customerEmail = trim((string) ($bill['email'] ?? ''));
if ($customerEmail !== '' && !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
    $customerEmail = '';
}

try {
    $session = $gateway->createCheckout([
        'bill_id' => $billId,
        'reference' => $reference,
        'amount_cents' => $amountCents,
        'currency' => 'PHP',
        'description' => $description,
        'customer_name' => (string) ($bill['full_name'] ?? ''),
        'customer_email' => $customerEmail,
        'account_number' => (string) ($bill['account_number'] ?? ''),
    ]);

    $updatedNow = date('Y-m-d H:i:s');
    $stmt = $conn->prepare(
        'UPDATE online_checkouts
         SET provider_session_id = ?, checkout_url = ?, expires_at = ?, updated_at = ?
         WHERE checkout_id = ?'
    );
    $sessionId = (string) ($session['session_id'] ?? '');
    $checkoutUrl = (string) ($session['checkout_url'] ?? '');
    $expiresAt = $session['expires_at'] ?? null;
    $stmt->bind_param('ssssi', $sessionId, $checkoutUrl, $expiresAt, $updatedNow, $checkoutId);
    $stmt->execute();
    $stmt->close();

    try {
        $details = sprintf(
            'Checkout %s; bill #%d; provider %s; amount ₱%s',
            $reference,
            $billId,
            $provider,
            $amount
        );
        $action = 'CHECKOUT_CREATE';
        $stmt = $conn->prepare('INSERT INTO audit_log (user_id, action, details, log_time) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('isss', $userId, $action, $details, $updatedNow);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $auditError) {
        error_log('[RaySirPay checkout audit] ' . $auditError->getMessage());
    }

    $_SESSION['success_msg'] = 'Payment link created. Copy it and share it with the customer.';
    header("Location: {$redirect}?created={$checkoutId}");
    exit();
} catch (Throwable $e) {
    $reason = sf_payment_text($e->getMessage(), 500);
    try {
        $status = 'failed';
        $failedNow = date('Y-m-d H:i:s');
        $stmt = $conn->prepare(
            'UPDATE online_checkouts SET status = ?, failure_reason = ?, updated_at = ? WHERE checkout_id = ?'
        );
        $stmt->bind_param('sssi', $status, $reason, $failedNow, $checkoutId);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $updateError) {
        error_log('[RaySirPay checkout failure state] ' . $updateError->getMessage());
    }

    error_log('[RaySirPay checkout create] ' . $e->getMessage());
    $_SESSION['error_msg'] = 'The ' . $gateway->label()
        . ' payment link could not be created. Please check the gateway credentials and try again.';
    header("Location: {$redirect}");
    exit();
}
