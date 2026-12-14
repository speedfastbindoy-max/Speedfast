<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../config/helpers.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: /SPEEDFAST/index.php?page=signin");
    exit();
}
if (!in_array($_SESSION['role'] ?? '', ['Admin'], true)) {
    http_response_code(403);
    exit('You do not have permission to view this page.');
}

require_once __DIR__ . '/../../config/db.php';

$year_month = query_string('month');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $year_month)) {
    $year_month = date('Y-m');
}

$summary_query = "
    SELECT
        IFNULL(SUM(amount_paid), 0) AS total_revenue,
        COUNT(payment_id) AS total_transactions,
        IFNULL(AVG(amount_paid), 0) AS average_transaction
    FROM payments
    WHERE DATE_FORMAT(payment_date, '%Y-%m') = ?
";
$stmt = $conn->prepare($summary_query);
$stmt->bind_param("s", $year_month);
$stmt->execute();
$summary = $stmt->get_result()->fetch_assoc();
$stmt->close();

$breakdown_query = "
    SELECT
        payment_method,
        IFNULL(SUM(amount_paid), 0) AS method_total,
        COUNT(payment_id) AS method_count
    FROM payments
    WHERE DATE_FORMAT(payment_date, '%Y-%m') = ?
    GROUP BY payment_method
    ORDER BY method_total DESC
";
$stmt = $conn->prepare($breakdown_query);
$stmt->bind_param("s", $year_month);
$stmt->execute();
$breakdown = $stmt->get_result();
$stmt->close();

$page_title = 'Monthly Revenue Report';
include __DIR__ . '/../../src/header.php';
?>
<main class="sf-page sf-report-page" id="main-content">
  <div class="sf-page-inner">
    <section class="sf-page-heading">
      <div>
        <span class="sf-eyebrow">Revenue analytics</span>
        <h1>Monthly revenue</h1>
        <p>Financial summary for <?= date('F Y', strtotime($year_month . '-01')) ?>.</p>
      </div>
      <div class="sf-heading-actions no-print">
        <a href="/SPEEDFAST/modules/reports/index.php" class="sf-btn sf-btn-ghost">← Back to reports</a>
        <button type="button" onclick="window.print()" class="sf-btn sf-btn-secondary">Print report</button>
      </div>
    </section>

    <form method="GET" class="sf-filter-bar no-print">
      <div class="sf-filter-inline">
        <div class="sf-field">
          <label for="revenueMonth">Report month</label>
          <input id="revenueMonth" type="month" name="month" value="<?= htmlspecialchars($year_month, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <button type="submit" class="sf-btn sf-btn-primary">Generate report</button>
        <a href="/SPEEDFAST/modules/reports/sales_report.php" class="sf-btn sf-btn-ghost">Current month</a>
      </div>
    </form>

    <section class="sf-metric-grid" aria-label="Revenue summary">
      <article class="sf-metric-card">
        <div class="sf-metric-top"><span class="sf-metric-label">Gross revenue</span><span class="sf-metric-icon green" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/></svg></span></div>
        <strong class="sf-metric-money">₱<?= number_format((float) $summary['total_revenue'], 2) ?></strong>
        <span class="sf-metric-foot">Total recorded collections</span>
      </article>
      <article class="sf-metric-card">
        <div class="sf-metric-top"><span class="sf-metric-label">Transactions</span><span class="sf-metric-icon blue" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M4 12h16M4 17h10"/></svg></span></div>
        <strong><?= number_format((int) $summary['total_transactions']) ?></strong>
        <span class="sf-metric-foot">Payments recorded this month</span>
      </article>
      <article class="sf-metric-card">
        <div class="sf-metric-top"><span class="sf-metric-label">Average ticket</span><span class="sf-metric-icon cyan" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m7 14 4-4 3 3 6-7"/></svg></span></div>
        <strong class="sf-metric-money">₱<?= number_format((float) $summary['average_transaction'], 2) ?></strong>
        <span class="sf-metric-foot">Average collection per transaction</span>
      </article>
    </section>

    <section class="sf-panel">
      <div class="sf-panel-heading">
        <div>
          <h2 class="sf-panel-title">Revenue by payment method</h2>
          <p class="sf-panel-subtitle">Collections grouped by the method recorded at the cashier station.</p>
        </div>
        <span class="sf-record-count"><?= number_format($breakdown->num_rows) ?> methods</span>
      </div>

      <div class="sf-table-scroll">
        <table class="sf-data-table">
          <caption class="sr-only">Revenue breakdown by payment method</caption>
          <thead>
            <tr><th>Payment method</th><th>Transactions</th><th>Amount collected</th></tr>
          </thead>
          <tbody>
            <?php if ($breakdown->num_rows > 0): ?>
              <?php while ($row = $breakdown->fetch_assoc()): ?>
                <tr>
                  <td><span class="sf-table-primary"><?= htmlspecialchars($row['payment_method']) ?></span></td>
                  <td><?= number_format((int) $row['method_count']) ?></td>
                  <td><strong class="sf-money-positive">₱<?= number_format((float) $row['method_total'], 2) ?></strong></td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr>
                <td colspan="3">
                  <div class="sf-empty-state">
                    <span>₱</span>
                    <strong>No collections for this period</strong>
                    <p>Choose another month or record a payment to populate this report.</p>
                  </div>
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <div class="sf-table-footer">
        <span>Report period: <strong><?= date('F Y', strtotime($year_month . '-01')) ?></strong></span>
        <span>Amounts in Philippine pesos</span>
      </div>
    </section>
  </div>
</main>

<?php include __DIR__ . '/../../src/footer.php'; ?>
