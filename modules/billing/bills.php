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
require_once __DIR__ . '/../../config/db.php';
$success_msg = ''; $error_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_bills'])) {
    if (!isset($_POST['csrf_token'], $_SESSION['csrf_token']) || !is_string($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error_msg = 'Security token expired. Refresh the page and try again.';
    } else {
        $current_month = date('Y-m'); $billing_date = date('Y-m-d'); $count = 0;
        try {
            $conn->begin_transaction();
            $query = "SELECT a.account_id, s.monthly_rate FROM accounts a JOIN customers c ON a.customer_id = c.customer_id AND c.status = 'active' JOIN services s ON a.service_id = s.service_id JOIN billing_schedules bs ON a.account_id = bs.account_id WHERE a.status = 'Active' AND bs.billing_day = DAY(CURDATE()) AND NOT EXISTS (SELECT 1 FROM bills existing_bill WHERE existing_bill.account_id = a.account_id AND DATE_FORMAT(existing_bill.bill_date, '%Y-%m') = ?) FOR UPDATE";
            $stmt = $conn->prepare($query); $stmt->bind_param('s', $current_month); $stmt->execute(); $accounts = $stmt->get_result();
            while ($row = $accounts->fetch_assoc()) {
                $acc_id = (int) $row['account_id']; $monthly_rate = (float) $row['monthly_rate'];
                // Lock account row to prevent race conditions during concurrent billing
                $acct_stmt = $conn->prepare("SELECT * FROM accounts WHERE account_id = ? FOR UPDATE");
                $acct_stmt->bind_param('i', $acc_id); $acct_stmt->execute(); $acct_stmt->close();
                $prev_stmt = $conn->prepare("SELECT GREATEST(b.total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id), 0), 0) AS ledger_balance FROM bills b WHERE b.account_id = ? ORDER BY b.bill_date DESC, b.bill_id DESC LIMIT 1");
                $prev_stmt->bind_param('i', $acc_id); $prev_stmt->execute(); $prev_bill = $prev_stmt->get_result()->fetch_assoc(); $prev_stmt->close();
                $balance_forward = (float) ($prev_bill['ledger_balance'] ?? 0); $total_amount = $monthly_rate + $balance_forward;
                $ins = $conn->prepare("INSERT INTO bills (account_id, bill_date, amount_due, balance_forward, total_amount, amount_paid, remaining_balance, status) VALUES (?, ?, ?, ?, ?, 0.00, ?, 'Unpaid')");
                $ins->bind_param('isdddd', $acc_id, $billing_date, $monthly_rate, $balance_forward, $total_amount, $total_amount); $ins->execute(); $ins->close(); $count++;
            }
            $stmt->close(); $conn->commit();
            if ($count > 0) $success_msg = "Successfully generated {$count} bill(s) for " . date('F Y') . '.';
            else $error_msg = "No accounts are scheduled for billing today (" . date('F j') . '), or all eligible accounts already have a bill this month.';
        } catch (Throwable $e) { try { $conn->rollback(); } catch (Throwable $ignored) {} error_log('[RaySirPay billing generation] ' . $e->getMessage()); $error_msg = 'Bill generation failed. No new bills were saved. Please check the server log.'; }
    }
}
$summary = $conn->query("SELECT COUNT(*) AS bill_count, COALESCE(SUM(total_amount),0) AS billed_total, COALESCE(SUM(GREATEST(total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = bills.bill_id),0),0)),0) AS outstanding_total, SUM(CASE WHEN due_date < CURDATE() AND GREATEST(total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = bills.bill_id),0),0)>0 THEN 1 ELSE 0 END) AS overdue_count FROM bills")->fetch_assoc();
$bills = $conn->query("SELECT b.*, a.account_number, c.full_name, COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id), 0) AS ledger_paid, GREATEST(b.total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id), 0), 0) AS ledger_balance, CASE WHEN GREATEST(b.total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id), 0), 0) = 0 THEN 'Paid' WHEN COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id), 0) > 0 THEN 'Partially Paid' ELSE 'Unpaid' END AS ledger_status FROM bills b JOIN accounts a ON b.account_id = a.account_id JOIN customers c ON a.customer_id = c.customer_id ORDER BY b.bill_date DESC, b.bill_id DESC");
$page_title = 'Billing Center';
include __DIR__ . '/../../src/header.php';
?>
<main class="sf-page sf-billing-page" id="main-content"><div class="sf-page-inner">
  <section class="sf-page-heading"><div><span class="sf-eyebrow">Revenue operations</span><h1>Billing center</h1><p>Generate scheduled bills and monitor account balances in one place.</p></div><div class="sf-heading-actions"><form method="POST" style="margin:0"><?= csrf_field(); ?><button type="submit" name="generate_bills" class="sf-btn sf-btn-primary sf-btn-lg"><span aria-hidden="true">＋</span> Generate today’s bills</button></form></div></section>
  <?php if ($success_msg): ?><div class="sf-inline-alert success" role="status"><span>✓</span><?= htmlspecialchars($success_msg) ?></div><?php endif; ?>
  <?php if ($error_msg): ?><div class="sf-inline-alert <?= strpos($error_msg, 'No accounts') === 0 ? 'warning' : 'error' ?>" role="alert"><span>!</span><?= htmlspecialchars($error_msg) ?></div><?php endif; ?>
  <section class="sf-billing-summary" aria-label="Billing summary">
    <article class="sf-billing-summary-card"><span class="sf-summary-icon blue">▤</span><div><span>Total bills</span><strong><?= number_format((int)($summary['bill_count'] ?? 0)) ?></strong></div></article>
    <article class="sf-billing-summary-card"><span class="sf-summary-icon cyan">₱</span><div><span>Total billed</span><strong>₱<?= number_format((float)($summary['billed_total'] ?? 0), 2) ?></strong></div></article>
    <article class="sf-billing-summary-card"><span class="sf-summary-icon rose">↘</span><div><span>Outstanding</span><strong>₱<?= number_format((float)($summary['outstanding_total'] ?? 0), 2) ?></strong></div></article>
    <article class="sf-billing-summary-card"><span class="sf-summary-icon amber">◷</span><div><span>Overdue bills</span><strong><?= number_format((int)($summary['overdue_count'] ?? 0)) ?></strong></div></article>
  </section>
  <section class="sf-panel sf-billing-table-panel"><div class="sf-panel-heading"><div><h2>All bills</h2><p>Balances and payment statuses are calculated from the payment ledger.</p></div><span class="sf-record-count"><?= number_format($bills ? $bills->num_rows : 0) ?> records</span></div>
    <div class="sf-table-scroll"><table class="sf-data-table sf-billing-table"><caption class="sr-only">All generated bills and their payment status</caption><thead><tr><th>Customer / account</th><th>Monthly charge</th><th>Previous balance</th><th>Total due</th><th>Paid</th><th>Balance</th><th>Due date</th><th>Status</th></tr></thead><tbody>
    <?php if ($bills && $bills->num_rows > 0): while ($row = $bills->fetch_assoc()): $status = $row['ledger_status']; $chip = $status === 'Paid' ? 'success' : ($status === 'Partially Paid' ? 'warning' : 'danger'); ?>
      <tr><td><span class="sf-table-primary"><?= htmlspecialchars($row['full_name']) ?></span><span class="sf-table-secondary"><?= htmlspecialchars($row['account_number']) ?> · Bill #<?= (int)$row['bill_id'] ?></span></td><td>₱<?= number_format((float)$row['amount_due'], 2) ?></td><td>₱<?= number_format((float)$row['balance_forward'], 2) ?></td><td><strong>₱<?= number_format((float)$row['total_amount'], 2) ?></strong></td><td class="sf-money-positive">₱<?= number_format((float)$row['ledger_paid'], 2) ?></td><td class="<?= (float)$row['ledger_balance'] > 0 ? 'sf-money-negative' : 'sf-money-positive' ?>"><strong>₱<?= number_format((float)$row['ledger_balance'], 2) ?></strong></td><td><?= $row['due_date'] ? date('M d, Y', strtotime($row['due_date'])) : '—' ?></td><td><span class="sf-status-chip <?= $chip ?>"><span></span><?= htmlspecialchars($status) ?></span></td></tr>
    <?php endwhile; else: ?><tr><td colspan="8"><div class="sf-empty-state"><span>▤</span><strong>No bills found</strong><p>Generate bills when an account reaches its scheduled billing date.</p></div></td></tr><?php endif; ?>
    </tbody></table></div>
  </section>
</div></main>
<?php include __DIR__ . '/../../src/footer.php'; ?>