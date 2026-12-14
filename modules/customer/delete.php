<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../config/helpers.php';
if (!is_logged_in()) {
    redirect(base_url() . 'index.php?page=signin');
}
if (!is_admin()) {
    http_response_code(403);
    exit('Admin access required.');
}

$redirectUrl = '/SPEEDFAST/modules/customer/index.php';
$params = [];
if (is_string($_POST['search'] ?? null) && $_POST['search'] !== '') $params['search'] = trim($_POST['search']);
if (is_scalar($_POST['page'] ?? null) && (int) $_POST['page'] > 1) $params['page'] = (int) $_POST['page'];
if ($params) $redirectUrl .= '?' . http_build_query($params);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['error'] = 'Invalid request method.';
    header('Location: ' . $redirectUrl); exit();
}
if (!isset($_POST['csrf_token'], $_SESSION['csrf_token']) || !is_string($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    $_SESSION['error'] = 'Security token expired. Refresh the page and try again.';
    header('Location: ' . $redirectUrl); exit();
}
$customerId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$customerId || $customerId < 1) {
    $_SESSION['error'] = 'Invalid customer ID.';
    header('Location: ' . $redirectUrl); exit();
}

require_once __DIR__ . '/../../config/db.php';
try {
    $conn->begin_transaction();
    $stmt = $conn->prepare("UPDATE customers SET status = 'inactive' WHERE customer_id = ? AND status <> 'inactive'");
    $stmt->bind_param('i', $customerId);
    $stmt->execute();
    $changed = $stmt->affected_rows;
    $stmt->close();
    if ($changed < 1) throw new DomainException('Customer not found or already inactive.');

    // Deactivating a customer must also stop their service accounts so they
    // cannot appear in active-account lists, receive new bills, or be approved.
    $accountStmt = $conn->prepare("UPDATE accounts SET status = 'Inactive' WHERE customer_id = ? AND status IN ('Active', 'Pending')");
    $accountStmt->bind_param('i', $customerId);
    $accountStmt->execute();
    $accountsChanged = $accountStmt->affected_rows;
    $accountStmt->close();

    $userId = (int) $_SESSION['user_id'];
    $action = 'CUSTOMER_STATUS';
    $details = 'Customer #' . $customerId . ' marked inactive; '
        . $accountsChanged . ' service account(s) deactivated; records retained.';
    $log = $conn->prepare('INSERT INTO audit_log (user_id, action, details) VALUES (?, ?, ?)');
    $log->bind_param('iss', $userId, $action, $details);
    $log->execute();
    $log->close();
    $conn->commit();
    $_SESSION['success'] = 'Customer marked inactive. Financial history was retained.';
} catch (Throwable $e) {
    try { $conn->rollback(); } catch (Throwable $ignored) {}
    error_log('[RaySirPay customer status] ' . $e->getMessage());
    $_SESSION['error'] = $e instanceof DomainException ? $e->getMessage() : 'Could not update customer status.';
}
header('Location: ' . $redirectUrl);
exit();
?>