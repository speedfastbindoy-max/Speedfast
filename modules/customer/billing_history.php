<?php
// customer_billing_history.php - Show billing history for a specific customer
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../config/csrf.php';
if (!isset($_SESSION['user_id'])) { header('Location: /SPEEDFAST/index.php?page=signin'); exit(); }
if (($_SESSION['role'] ?? '') !== 'Admin') { http_response_code(403); exit('Admin access required.'); }
require_once __DIR__ . '/../../config/db.php';

$customer_id = filter_input(INPUT_GET, 'customer_id', FILTER_VALIDATE_INT) ?: 0;

if ($customer_id < 1) {
    $_SESSION['error'] = 'Customer ID is required.';
    header('Location: /SPEEDFAST/modules/customer/index.php');
    exit();
}

// Get customer details
$customerStmt = $conn->prepare("SELECT c.*, a.account_number FROM customers c LEFT JOIN accounts a ON c.customer_id = a.customer_id WHERE c.customer_id = ?");
$customerStmt->bind_param('i', $customer_id);
$customerStmt->execute();
$customer = $customerStmt->get_result()->fetch_assoc();
$customerStmt->close();

// Get billing history for this customer
$bills_query = "
    SELECT
        b.bill_id,
        b.bill_date,
        b.due_date,
        b.total_amount,
        COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id), 0) AS amount_paid,
        GREATEST(b.total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id), 0), 0) AS remaining_balance,
        CASE WHEN GREATEST(b.total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id), 0), 0) = 0 THEN 'Paid'
             WHEN COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id), 0) > 0 THEN 'Partially Paid'
             ELSE 'Unpaid' END AS bill_status,
        s.service_name,
        a.account_number
    FROM bills b
    JOIN accounts a ON b.account_id = a.account_id
    JOIN services s ON a.service_id = s.service_id
    WHERE a.customer_id = ?
    ORDER BY b.bill_date DESC
";
$bills_stmt = $conn->prepare($bills_query);
$bills_stmt->bind_param('i', $customer_id);
$bills_stmt->execute();
$bills_result = $bills_stmt->get_result();

if (!$customer) {
    $_SESSION['error'] = 'Customer not found.';
    header('Location: /SPEEDFAST/modules/customer/index.php');
    exit();
}

$page_title = 'Customer Billing History';
include __DIR__ . '/../../src/header.php';
?>

<main class="sf-page sf-auth-page" id="main-content">
    <div class="sf-page-inner">
        <div class="max-w-2xl mx-auto">

            <article class="sf-panel">
                <div class="sf-panel-heading">
                    <div>
                        <h2 class="sf-panel-title"><?= htmlspecialchars($customer['full_name'] ?? 'Customer') ?> Billing History</h2>
                        <p class="sf-panel-subtitle"><?= $customer['account_number'] ? 'Account: ' . htmlspecialchars($customer['account_number']) : '' ?></p>
                    </div>
                </div>
                <div class="sf-panel-content">
                    <div class="sf-customer-summary">
                        <div class="sf-avatar" aria-hidden="true"><?= htmlspecialchars(strtoupper(substr($customer['full_name'] ?? 'C', 0, 1))) ?></div>
                        <div class="sf-customer-summary-copy">
                            <strong><?= htmlspecialchars($customer['full_name'] ?? 'Customer') ?></strong>
                            <span>Account <?= htmlspecialchars($customer['account_number'] ?? '—') ?></span>
                            <small>Bill records: <?= number_format((int)($bills_result ? $bills_result->num_rows : 0)) ?></small>
                        </div>
                    </div>

                    <!-- Billing history table -->
                    <div>
                        <h3 class="sf-section-heading">Billing History</h3>

                        <?php if ($bills_result && $bills_result->num_rows > 0): ?>
                            <div class="sf-table-scroll">
                                <table class="sf-data-table w-full">
                                    <thead>
                                        <tr>
                                            <th>Bill Date</th>
                                            <th>Due Date</th>
                                            <th>Service Plan</th>
                                            <th>Total Amount</th>
                                            <th>Paid</th>
                                            <th>Remaining</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php while ($bill = $bills_result->fetch_assoc()): ?>
                                        <tr class="border-b last:border-0">
                                            <td><?= $bill['bill_date'] ? date('M d, Y', strtotime($bill['bill_date'])) : '—' ?></td>
                                            <td><?= $bill['due_date'] ? date('M d, Y', strtotime($bill['due_date'])) : '—' ?></td>
                                            <td><?= htmlspecialchars($bill['service_name']) ?></td>
                                            <td>₱<?= number_format((float) $bill['total_amount'], 2) ?></td>
                                            <td>₱<?= number_format((float) $bill['amount_paid'], 2) ?></td>
                                            <td>₱<?= number_format((float) $bill['remaining_balance'], 2) ?></td>
                                            <td>
                                                <span class="sf-status-chip <?= $bill['bill_status'] === 'Paid' ? 'success' : ($bill['bill_status'] === 'Partially Paid' ? 'warning' : 'danger') ?>">
                                                    <span></span><?= htmlspecialchars($bill['bill_status']) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="sf-empty-state text-center py-12">
                                <span>⌕</span>
                                <strong>No billing records found</strong>
                                <p>This customer has no billing records. They may be a new subscriber.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </article>

        </div>
    </div>
</main>

<?php include __DIR__ . '/../../src/footer.php'; ?>
