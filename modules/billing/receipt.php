<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../config/csrf.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['Admin', 'Cashier'], true)) {
    header('Location: /SPEEDFAST/index.php?page=signin');
    exit();
}

require_once __DIR__ . '/../../config/db.php';

$receipt_no = $_SESSION['receipt_no'] ?? null;
if (!is_string($receipt_no) || $receipt_no === '') {
    $receipt_no = is_string($_GET['receipt_no'] ?? null) ? trim($_GET['receipt_no']) : null;
}

if (!$receipt_no) {
    $_SESSION['error_msg'] = "No receipt found.";
    header("Location: /SPEEDFAST/index.php?page=pay");
    exit();
}

$stmt = $conn->prepare("
    SELECT
        pr.receipt_number,
        pr.issued_at,
        p.amount_paid,
        p.payment_method,
        p.reference_no,
        p.payment_source,
        p.gateway,
        b.bill_id,
        b.bill_date,
        b.due_date,
        b.total_amount,
        GREATEST(b.total_amount - COALESCE((SELECT SUM(p2.amount_paid) FROM payments p2 WHERE p2.bill_id = b.bill_id), 0), 0) AS remaining_balance,
        CASE WHEN GREATEST(b.total_amount - COALESCE((SELECT SUM(p3.amount_paid) FROM payments p3 WHERE p3.bill_id = b.bill_id), 0), 0) = 0 THEN 'Paid'
             WHEN COALESCE((SELECT SUM(p4.amount_paid) FROM payments p4 WHERE p4.bill_id = b.bill_id), 0) > 0 THEN 'Partially Paid'
             ELSE 'Unpaid' END AS bill_status,
        c.full_name,
        a.account_number,
        s.service_name,
        u.full_name     AS cashier_name
    FROM payment_receipts pr
    JOIN payments  p  ON pr.payment_id   = p.payment_id
    JOIN bills     b  ON p.bill_id       = b.bill_id
    JOIN accounts  a  ON b.account_id    = a.account_id
    JOIN customers c  ON a.customer_id   = c.customer_id
    JOIN services  s  ON a.service_id    = s.service_id
    LEFT JOIN users u ON p.processed_by = u.user_id
    WHERE pr.receipt_number = ?
    LIMIT 1
");
$stmt->bind_param("s", $receipt_no);
$stmt->execute();
$r = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$r) {
    $_SESSION['error_msg'] = "Receipt not found.";
    header("Location: /SPEEDFAST/index.php?page=pay");
    exit();
}

unset($_SESSION['receipt_no']);
$page_title = 'Payment Receipt';
include __DIR__ . '/../../src/header.php';

$fmt_money = fn($v) => '₱' . number_format((float)$v, 2);
$fmt_date  = fn($v) => date('F j, Y', strtotime($v));
$fmt_dt    = fn($v) => date('F j, Y g:i A', strtotime($v));
?>

<main id="main-content" class="sf-receipt-page">
  <div class="sf-receipt-toolbar no-print">
    <div class="sf-receipt-toolbar-links">
      <a href="/SPEEDFAST/modules/payments/index.php">← Back to payments</a>
      <?php if (($_SESSION['role'] ?? '') === 'Admin'): ?>
      <a href="/SPEEDFAST/modules/accounts/dashboard.php">← Back to dashboard</a>
      <?php endif; ?>
    </div>
    <button type="button" onclick="window.print()" class="sf-btn sf-btn-light sf-btn-sm">
      <span aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 9V3h12v6"/><rect x="6" y="14" width="12" height="8" rx="1"/></svg></span>
      Print receipt
    </button>
  </div>

  <article class="sf-receipt-card" id="receipt" aria-label="Payment receipt">
    <div class="sf-receipt-brand">
      <h1>SPEEDFAST</h1>
      <p>Official payment receipt</p>
      <small>Bindoy, Negros Oriental · speedfast@gmail.com</small>
    </div>

    <div class="sf-receipt-block">
      <h2>Receipt details</h2>
      <div class="sf-receipt-row"><span>Receipt no.</span><span><?= htmlspecialchars($r['receipt_number']) ?></span></div>
      <div class="sf-receipt-row"><span>Issued</span><span><?= $fmt_dt($r['issued_at']) ?></span></div>
      <div class="sf-receipt-row"><span>Processed by</span><span><?= htmlspecialchars($r['cashier_name'] ?? 'Former user') ?></span></div>
    </div>

    <div class="sf-receipt-block">
      <h2>Subscriber</h2>
      <div class="sf-receipt-row"><span>Customer</span><span><?= htmlspecialchars($r['full_name']) ?></span></div>
      <div class="sf-receipt-row"><span>Account no.</span><span><?= htmlspecialchars($r['account_number']) ?></span></div>
      <div class="sf-receipt-row"><span>Service plan</span><span><?= htmlspecialchars($r['service_name']) ?></span></div>
    </div>

    <div class="sf-receipt-block">
      <h2>Billing details</h2>
      <div class="sf-receipt-row"><span>Bill ID</span><span>#<?= htmlspecialchars($r['bill_id']) ?></span></div>
      <div class="sf-receipt-row"><span>Bill date</span><span><?= $fmt_date($r['bill_date']) ?></span></div>
      <div class="sf-receipt-row"><span>Due date</span><span><?= $fmt_date($r['due_date']) ?></span></div>
      <div class="sf-receipt-row"><span>Amount due</span><span><?= $fmt_money($r['total_amount']) ?></span></div>
      <div class="sf-receipt-row"><span>Payment method</span><span><?= htmlspecialchars($r['payment_method']) ?><?php if (($r['payment_source'] ?? 'manual') === 'online'): ?> · <?= htmlspecialchars(ucfirst((string) ($r['gateway'] ?? 'Online'))) ?><?php endif; ?></span></div>
      <?php if (!empty($r['reference_no'])): ?>
        <div class="sf-receipt-row"><span>Reference no.</span><span><?= htmlspecialchars($r['reference_no']) ?></span></div>
      <?php endif; ?>
    </div>

    <div class="sf-receipt-total">
      <span>Amount paid</span>
      <strong><?= $fmt_money($r['amount_paid']) ?></strong>
    </div>
    <div class="sf-receipt-row">
      <span>Remaining balance</span>
      <span><?= $fmt_money($r['remaining_balance']) ?></span>
    </div>

    <?php
    $is_paid = $r['bill_status'] === 'Paid';
    $label = $is_paid ? 'Paid in full' : 'Partially paid';
    ?>
    <div style="margin-top: 18px; text-align: center;">
      <span class="sf-receipt-status <?= $is_paid ? 'paid' : 'partial' ?>">
        <span aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
        <?= $label ?>
      </span>
    </div>

    <p class="sf-receipt-note">This is an official receipt. Please keep it for your records. Thank you for choosing SpeedFast Bindoy.</p>
  </article>
</main>

<style>
  .sf-receipt-toolbar-links {
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
  }

  @media print {
    .no-print { display: none; }
    body * { visibility: hidden; }
    #receipt, #receipt * { visibility: visible; }
    #receipt { position: absolute; top: 0; left: 0; width: 100%; box-shadow: none; }
    @page { margin: 12mm; }
  }
</style>

<?php include __DIR__ . '/../../src/footer.php'; ?>