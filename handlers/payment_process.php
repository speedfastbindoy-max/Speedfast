<?php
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$redirect = '/SPEEDFAST/index.php?page=pay';

if (!isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !is_string($_POST['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    $_SESSION['error_msg'] = 'Your session security token expired. Please try again.';
    header("Location: {$redirect}");
    exit();
}

if ($action === 'search') {
    $search = is_string($_POST['search_query'] ?? null) ? trim($_POST['search_query']) : '';
    if ($search === '') {
        $_SESSION['error_msg'] = 'Enter a customer name or account number.';
        header("Location: {$redirect}");
        exit();
    }

    $query = '%' . $search . '%';
    $stmt = $conn->prepare("SELECT
            c.full_name,
            a.account_number,
            a.account_id,
            b.bill_id,
            b.bill_date,
            b.due_date,
            GREATEST(b.total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id), 0), 0) AS remaining_balance,
            DATEDIFF(CURDATE(), b.bill_date) AS days_since_billed,
            DATEDIFF(CURDATE(), b.due_date) AS days_overdue
        FROM customers c
        INNER JOIN accounts a ON c.customer_id = a.customer_id
        INNER JOIN bills b ON a.account_id = b.account_id
        WHERE (c.full_name LIKE ? OR a.account_number LIKE ?)
          AND GREATEST(b.total_amount - COALESCE((SELECT SUM(p2.amount_paid) FROM payments p2 WHERE p2.bill_id = b.bill_id), 0), 0) > 0
        ORDER BY b.due_date ASC, b.bill_date ASC, b.bill_id ASC
        LIMIT 1");
    $stmt->bind_param('ss', $query, $query);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($data) {
        $_SESSION['search_result'] = $data;
        unset($_SESSION['error_msg']);
    } else {
        unset($_SESSION['search_result']);
        $_SESSION['error_msg'] = 'No outstanding bills were found for that customer or account.';
    }

    header("Location: {$redirect}");
    exit();
}

if ($action !== 'pay') {
    $_SESSION['error_msg'] = 'Invalid payment action.';
    header("Location: {$redirect}");
    exit();
}

$submittedNonce = is_string($_POST['payment_nonce'] ?? null) ? $_POST['payment_nonce'] : '';
if ($submittedNonce === '' || empty($_SESSION['payment_nonce']) || !hash_equals($_SESSION['payment_nonce'], $submittedNonce)) {
    $_SESSION['error_msg'] = 'This payment form has already been used or expired. Search for the bill again before retrying.';
    header("Location: {$redirect}");
    exit();
}
unset($_SESSION['payment_nonce']);

// Regenerate CSRF token after successful payment to prevent form reuse
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$billId = filter_input(INPUT_POST, 'bill_id', FILTER_VALIDATE_INT);
$amountRaw = is_string($_POST['amount'] ?? null) ? trim($_POST['amount']) : '';
$method = is_string($_POST['payment_method'] ?? null) ? trim($_POST['payment_method']) : 'Cash';
$referenceNo = is_string($_POST['reference_no'] ?? null) ? trim($_POST['reference_no']) : '';
$allowedMethods = ['Cash', 'Bank Transfer', 'GCash QR Ph', 'Maya QR Ph'];

if (!$billId || $billId < 1 || !preg_match('/^\d+(?:\.\d{1,2})?$/', $amountRaw) || !in_array($method, $allowedMethods, true)) {
    $_SESSION['error_msg'] = 'Invalid payment details. Check the amount and payment method.';
    header("Location: {$redirect}");
    exit();
}

if (strlen($referenceNo) > 100) {
    $_SESSION['error_msg'] = 'The reference number is too long. Keep it under 100 characters.';
    header("Location: {$redirect}");
    exit();
}

// Convert to cents before comparison to avoid floating-point input errors.
$amountCents = (int) round(((float) $amountRaw) * 100);
if ($amountCents <= 0) {
    $_SESSION['error_msg'] = 'Payment amount must be greater than zero.';
    header("Location: {$redirect}");
    exit();
}
$paymentDate = date('Y-m-d H:i:s');
$userId = (int) $_SESSION['user_id'];

try {
    $result = sf_record_payment($conn, [
        'bill_id' => $billId,
        'amount_cents' => $amountCents,
        'payment_method' => $method,
        'payment_source' => 'manual',
        'processed_by' => $userId,
        'verified_by' => $userId,
        'verified_at' => $paymentDate,
        'payment_date' => $paymentDate,
        'reference_no' => $referenceNo,
        'audit_actor_id' => $userId,
    ]);

    unset($_SESSION['search_result']);
    $_SESSION['success_msg'] = 'Payment recorded successfully. Receipt: ' . $result['receipt_no'];
    $_SESSION['receipt_no'] = $result['receipt_no'];
} catch (Throwable $e) {
    error_log('[RaySirPay payment] ' . $e->getMessage());
    $_SESSION['error_msg'] = $e instanceof DomainException ? $e->getMessage() : 'Payment could not be processed. No changes were saved; please try again.';
}

header("Location: {$redirect}");
exit();
?>