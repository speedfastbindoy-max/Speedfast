<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../config/helpers.php';
if (!isset($_SESSION['user_id'])) { header('Location: /SPEEDFAST/index.php?page=signin'); exit(); }
if (($_SESSION['role'] ?? '') !== 'Admin') { http_response_code(403); exit('Admin access required.'); }
require_once __DIR__ . '/../../config/db.php';

$search = query_string('search');
$params = [];
$types = '';
$where = "b.due_date < CURDATE() AND GREATEST(b.total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id), 0), 0) > 0";
if ($search !== '') {
    $where .= ' AND (c.full_name LIKE ? OR a.account_number LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like; $params[] = $like; $types .= 'ss';
}
$sql = "SELECT b.bill_id, b.bill_date, b.due_date, c.full_name, c.contact_no, a.account_number,
               b.total_amount,
               COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id), 0) AS amount_paid,
               GREATEST(b.total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = b.bill_id), 0), 0) AS outstanding,
               DATEDIFF(CURDATE(), b.due_date) AS days_overdue
        FROM bills b JOIN accounts a ON b.account_id = a.account_id
        JOIN customers c ON a.customer_id = c.customer_id
        WHERE {$where}
        ORDER BY b.due_date ASC, c.full_name ASC";
$stmt = $conn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$rows = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$totalOutstanding = array_sum(array_map(static fn($row) => (float) $row['outstanding'], $rows));
$page_title = 'Overdue and Arrears Report';
include __DIR__ . '/../../src/header.php';
?>
<main class="sf-page sf-report-page" id="main-content">
  <div class="sf-page-inner">
    <section class="sf-page-heading">
      <div>
        <span class="sf-eyebrow">Collections follow-up</span>
        <h1>Overdue &amp; arrears</h1>
        <p>Outstanding balances calculated from recorded payment history.</p>
      </div>
      <div class="sf-heading-actions no-print">
        <a href="/SPEEDFAST/modules/reports/index.php" class="sf-btn sf-btn-ghost">← Back to reports</a>
        <button type="button" onclick="window.print()" class="sf-btn sf-btn-secondary">Print report</button>
      </div>
    </section>

    <form method="GET" class="sf-filter-bar no-print" role="search">
      <div class="sf-filter-inline">
        <div class="sf-field">
          <label for="arrearsSearch">Search</label>
          <input id="arrearsSearch" type="search" name="search" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Customer name or account number">
        </div>
        <button type="submit" class="sf-btn sf-btn-primary">Search</button>
        <?php if ($search !== ''): ?>
          <a href="/SPEEDFAST/modules/reports/arrears_report.php" class="sf-btn sf-btn-ghost">Clear</a>
        <?php endif; ?>
      </div>
    </form>

    <section class="sf-metric-grid is-two" aria-label="Arrears summary">
      <article class="sf-metric-card">
        <div class="sf-metric-top"><span class="sf-metric-label">Overdue bills</span><span class="sf-metric-icon rose" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/><path d="M12 9v4M12 17h.01"/></svg></span></div>
        <strong><?= number_format(count($rows)) ?></strong>
        <span class="sf-metric-foot">Bills past their due date</span>
      </article>
      <article class="sf-metric-card sf-metric-highlight">
        <div class="sf-metric-top"><span class="sf-metric-label">Total outstanding</span><span class="sf-metric-icon amber" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/></svg></span></div>
        <strong class="sf-metric-money">₱<?= number_format($totalOutstanding, 2) ?></strong>
        <span class="sf-metric-foot">Unpaid balance across overdue bills</span>
      </article>
    </section>

    <section class="sf-panel">
      <div class="sf-panel-heading">
        <div>
          <h2 class="sf-panel-title">Overdue balances</h2>
          <p class="sf-panel-subtitle">Sorted by the oldest due date so follow-up starts with the most urgent account.</p>
        </div>
        <span class="sf-record-count"><?= number_format(count($rows)) ?> records</span>
      </div>

      <div class="sf-table-scroll">
        <table class="sf-data-table">
          <caption class="sr-only">Overdue bills and outstanding balances</caption>
          <thead>
            <tr><th>Bill</th><th>Customer / account</th><th>Due date</th><th>Days overdue</th><th>Total</th><th>Paid</th><th>Outstanding</th></tr>
          </thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr>
                <td colspan="7">
                  <div class="sf-empty-state">
                    <span>✓</span>
                    <strong>No overdue balances</strong>
                    <p>Every recorded bill is either paid or not yet past its due date.</p>
                  </div>
                </td>
              </tr>
            <?php else: foreach ($rows as $row): ?>
              <tr>
                <td><span class="sf-table-primary">#<?= (int) $row['bill_id'] ?></span><span class="sf-table-secondary"><?= date('M d, Y', strtotime($row['bill_date'])) ?></span></td>
                <td>
                  <span class="sf-table-primary"><?= htmlspecialchars($row['full_name']) ?></span>
                  <span class="sf-table-secondary"><?= htmlspecialchars($row['account_number']) ?><?= !empty($row['contact_no']) ? ' · ' . htmlspecialchars($row['contact_no']) : '' ?></span>
                </td>
                <td><?= !empty($row['due_date']) ? date('M d, Y', strtotime($row['due_date'])) : '—' ?></td>
                <td><span class="sf-status-chip warning"><span></span><?= (int) $row['days_overdue'] ?> days</span></td>
                <td>₱<?= number_format((float) $row['total_amount'], 2) ?></td>
                <td>₱<?= number_format((float) $row['amount_paid'], 2) ?></td>
                <td><strong class="sf-money-negative">₱<?= number_format((float) $row['outstanding'], 2) ?></strong></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>

      <div class="sf-table-footer">
        <span>Total outstanding: <strong>₱<?= number_format($totalOutstanding, 2) ?></strong></span>
        <span>Amounts in Philippine pesos</span>
      </div>
    </section>
  </div>
</main>

<?php include __DIR__ . '/../../src/footer.php'; ?>
