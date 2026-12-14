<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../config/helpers.php';
if (!is_logged_in()) redirect(base_url() . 'index.php?page=signin');
if (!is_admin()) {
    http_response_code(403);
    exit('Admin access required.');
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../app/services/bootstrap.php';

$total_cust = (int) $conn->query("SELECT COUNT(*) AS count FROM customers WHERE status = 'active'")->fetch_assoc()['count'];
$active_acc = (int) $conn->query("SELECT COUNT(*) AS count FROM accounts a JOIN customers c ON a.customer_id = c.customer_id WHERE a.status = 'Active' AND c.status = 'active'")->fetch_assoc()['count'];
$pending_acc = (int) $conn->query("SELECT COUNT(*) AS count FROM accounts WHERE status = 'Pending' AND application_status IN ('Pending','Under Review')")->fetch_assoc()['count'];
$approved_awaiting = (int) $conn->query("SELECT COUNT(*) AS count FROM accounts WHERE status = 'Pending' AND application_status = 'Approved'")->fetch_assoc()['count'];
$notification_failures = (int) $conn->query("SELECT COUNT(*) AS count FROM application_notifications WHERE status = 'failed'")->fetch_assoc()['count'];
$unpaid_data = $conn->query("SELECT COUNT(*) AS count, COALESCE(SUM(GREATEST(total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = bills.bill_id), 0), 0)), 0) AS total FROM bills WHERE GREATEST(total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = bills.bill_id), 0), 0) > 0")->fetch_assoc();
$unpaid_count = (int) ($unpaid_data['count'] ?? 0);
$total_unpaid_amount = (float) ($unpaid_data['total'] ?? 0);
$collections = (float) ($conn->query("SELECT COALESCE(SUM(amount_paid), 0) AS total FROM payments WHERE DATE(payment_date) = CURDATE()")->fetch_assoc()['total'] ?? 0);
$overdue_count = (int) $conn->query("SELECT COUNT(*) AS count FROM bills WHERE due_date < CURDATE() AND GREATEST(total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payments p WHERE p.bill_id = bills.bill_id), 0), 0) > 0")->fetch_assoc()['count'];

$monthLabels = []; $monthCollections = [];
for ($i = 5; $i >= 0; $i--) {
    $month = date('Y-m', strtotime(date('Y-m-01') . " -{$i} months"));
    $monthLabels[] = date('M Y', strtotime($month . '-01'));
    $monthCollections[$month] = 0.0;
}
$trend = $conn->query("SELECT DATE_FORMAT(payment_date, '%Y-%m') AS payment_month, SUM(amount_paid) AS total FROM payments WHERE payment_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01') GROUP BY DATE_FORMAT(payment_date, '%Y-%m') ORDER BY payment_month");
while ($trendRow = $trend->fetch_assoc()) if (array_key_exists($trendRow['payment_month'], $monthCollections)) $monthCollections[$trendRow['payment_month']] = (float) $trendRow['total'];
$monthValues = array_values($monthCollections);
$methodLabels = []; $methodValues = [];
$methodResult = $conn->query("SELECT COALESCE(NULLIF(payment_method, ''), 'Unspecified') AS method, SUM(amount_paid) AS total FROM payments WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY COALESCE(NULLIF(payment_method, ''), 'Unspecified') ORDER BY total DESC");
while ($methodRow = $methodResult->fetch_assoc()) { $methodLabels[] = $methodRow['method']; $methodValues[] = (float) $methodRow['total']; }

$pending_sql = "SELECT a.account_id, a.account_number, a.application_status, c.full_name, s.service_name, COALESCE(a.submitted_at, a.start_date) AS submitted_at FROM accounts a JOIN customers c ON a.customer_id = c.customer_id JOIN services s ON a.service_id = s.service_id WHERE a.status = 'Pending' AND a.application_status IN ('Pending','Under Review') ORDER BY COALESCE(a.submitted_at, a.start_date) DESC LIMIT 5";
$pending_res = $conn->query($pending_sql);
$active_res = $conn->query("SELECT a.account_number, c.full_name, a.status FROM accounts a JOIN customers c ON a.customer_id = c.customer_id WHERE a.status = 'Active' AND c.status = 'active' ORDER BY a.account_id DESC LIMIT 5");
$page_title = 'Dashboard';
include __DIR__ . '/../../src/header.php';
?>
<main class="sf-page sf-dashboard" id="main-content">
  <div class="sf-page-inner">
    <section class="sf-page-heading sf-dashboard-heading">
      <div><span class="sf-eyebrow">Workspace overview</span><h1>Good day, <?= htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8') ?>.</h1><p>Here’s what’s happening across your billing and subscriber operations.</p></div>
      <div class="sf-heading-actions"><span class="sf-system-status"><span></span> System ready</span><a class="sf-btn sf-btn-ghost" href="/SPEEDFAST/modules/notifications/index.php">Notification log</a><a class="sf-btn sf-btn-primary" href="/SPEEDFAST/modules/reports/index.php">View reports <span aria-hidden="true">↗</span></a></div>
    </section>

    <?php if ($notification_failures > 0): ?>
      <div class="sf-inline-alert error" role="alert"><span aria-hidden="true">!</span><div><strong><?= number_format($notification_failures) ?> notification<?= $notification_failures === 1 ? '' : 's' ?> failed to deliver.</strong> The application decisions are still recorded. Open the notification log to retry failed email or SMS records.</div></div>
    <?php endif; ?>
    <?php if ($approved_awaiting > 0): ?>
      <div class="sf-inline-alert warning" role="status"><span aria-hidden="true">!</span><div><strong><?= number_format($approved_awaiting) ?> approved application<?= $approved_awaiting === 1 ? '' : 's' ?> awaiting activation.</strong> Complete installation first, then activate service from the application record. Approved applications are not yet billable subscribers.</div></div>
    <?php endif; ?>

    <section class="sf-metric-grid" aria-label="Business summary">
      <article class="sf-metric-card">
        <div class="sf-metric-top"><span class="sf-metric-label">Active customers</span><span class="sf-metric-icon blue" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span></div>
        <strong data-counter="<?= $total_cust ?>"><?= number_format($total_cust) ?></strong><span class="sf-metric-foot">Active customer profiles</span>
      </article>
      <article class="sf-metric-card">
        <div class="sf-metric-top"><span class="sf-metric-label">Active subscribers</span><span class="sf-metric-icon cyan" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14 0"/><path d="M8.5 16.03a6 6 0 0 1 7 0"/><path d="M2 8.82a15 15 0 0 1 20 0"/><circle cx="12" cy="20" r="1"/></svg></span></div>
        <strong data-counter="<?= $active_acc ?>"><?= number_format($active_acc) ?></strong><span class="sf-metric-foot">Accounts with active service</span>
      </article>
      <article class="sf-metric-card">
        <div class="sf-metric-top"><span class="sf-metric-label">Pending applications</span><span class="sf-metric-icon amber" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 14l2 2 4-4"/></svg></span></div>
        <strong data-counter="<?= $pending_acc ?>"><?= number_format($pending_acc) ?></strong><a class="sf-metric-link" href="/SPEEDFAST/modules/accounts/applications.php">Review applications <span aria-hidden="true">→</span></a><?php if ($approved_awaiting > 0): ?><span class="sf-metric-foot"><?= number_format($approved_awaiting) ?> approved, awaiting activation</span><?php endif; ?>
      </article>
      <article class="sf-metric-card">
        <div class="sf-metric-top"><span class="sf-metric-label">Overdue bills</span><span class="sf-metric-icon rose" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/><path d="M12 9v4M12 17h.01"/></svg></span></div>
        <strong data-counter="<?= $overdue_count ?>"><?= number_format($overdue_count) ?></strong><span class="sf-metric-foot">Bills beyond their due date</span>
      </article>
      <article class="sf-metric-card">
        <div class="sf-metric-top"><span class="sf-metric-label">Outstanding balance</span><span class="sf-metric-icon rose" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/></svg></span></div>
        <strong class="sf-metric-money" data-counter="<?= (float) $total_unpaid_amount ?>" data-counter-prefix="₱" data-counter-decimals="2">₱<?= number_format($total_unpaid_amount, 2) ?></strong><span class="sf-metric-foot"><?= number_format($unpaid_count) ?> unpaid or partially paid bills</span>
      </article>
      <article class="sf-metric-card sf-metric-highlight">
        <div class="sf-metric-top"><span class="sf-metric-label">Collected today</span><span class="sf-metric-icon green" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span></div>
        <strong class="sf-metric-money" data-counter="<?= (float) $collections ?>" data-counter-prefix="₱" data-counter-decimals="2">₱<?= number_format($collections, 2) ?></strong><span class="sf-metric-foot">Payments recorded today</span>
      </article>
    </section>

    <section class="sf-chart-grid">
      <article class="sf-panel sf-chart-panel"><div class="sf-panel-heading"><div><h2>Collection trend</h2><p>Payments recorded over the last six months</p></div><span class="sf-panel-icon" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 6-7"/></svg></span></div><div class="sf-chart-wrap"><canvas id="collectionTrend" role="img" aria-label="Monthly collection trend chart">Monthly collections over the last six months.</canvas></div></article>
      <article class="sf-panel sf-chart-panel"><div class="sf-panel-heading"><div><h2>Collections by method</h2><p>Payment distribution for the last six months</p></div><span class="sf-panel-icon" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/></svg></span></div><div class="sf-chart-wrap sf-chart-doughnut"><canvas id="paymentMethods" role="img" aria-label="Collections by payment method chart">Collections by payment method for the last six months.</canvas></div></article>
    </section>

    <section class="sf-table-grid">
      <article class="sf-panel sf-table-panel"><div class="sf-panel-heading"><div><h2>Applications to review</h2><p>New service requests awaiting approval</p></div><a class="sf-text-link" href="/SPEEDFAST/modules/accounts/applications.php">View all →</a></div><div class="sf-table-scroll"><table class="sf-data-table"><thead><tr><th>Customer</th><th>Plan</th><th>Applied</th><th></th></tr></thead><tbody>
      <?php if ($pending_res && $pending_res->num_rows > 0): while ($row = $pending_res->fetch_assoc()): ?>
        <?php $dashboardAppState = ApplicationStatus::application((string) $row['application_status']); ?>
        <tr><td><span class="sf-table-primary"><?= htmlspecialchars($row['full_name']) ?></span><span class="sf-table-secondary"><?= htmlspecialchars((string) $row['account_number']) ?> · <span class="sf-status-chip <?= $dashboardAppState['chip'] ?>" style="padding:2px 7px;font-size:9px;"><?= htmlspecialchars((string) $row['application_status']) ?></span></span></td><td><span class="sf-plan-chip"><?= htmlspecialchars($row['service_name']) ?></span></td><td><?= $row['submitted_at'] ? date('M d, Y', strtotime($row['submitted_at'])) : '—' ?></td><td><a class="sf-row-action" href="/SPEEDFAST/modules/accounts/application_view.php?id=<?= (int) $row['account_id'] ?>">Review</a></td></tr>
      <?php endwhile; else: ?><tr><td colspan="4"><div class="sf-empty-state"><span>✓</span><strong>You're all caught up</strong><p>There are no pending applications right now.</p></div></td></tr><?php endif; ?>
      </tbody></table></div></article>
      <article class="sf-panel sf-table-panel"><div class="sf-panel-heading"><div><h2>Recently active accounts</h2><p>Latest active subscriber records</p></div><a class="sf-text-link" href="/SPEEDFAST/modules/customer/index.php">Customers →</a></div><div class="sf-table-scroll"><table class="sf-data-table"><thead><tr><th>Account</th><th>Subscriber</th><th>Status</th></tr></thead><tbody>
      <?php if ($active_res && $active_res->num_rows > 0): while ($row = $active_res->fetch_assoc()): ?>
        <tr><td><span class="sf-account-number"><?= htmlspecialchars($row['account_number']) ?></span></td><td><span class="sf-table-primary"><?= htmlspecialchars($row['full_name']) ?></span></td><td><span class="sf-status-chip success"><span></span>Active</span></td></tr>
      <?php endwhile; else: ?><tr><td colspan="3"><div class="sf-empty-state"><span>⌁</span><strong>No active accounts yet</strong><p>Active subscribers will appear here.</p></div></td></tr><?php endif; ?>
      </tbody></table></div></article>
    </section>
  </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
const trendLabels = <?= json_encode($monthLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const trendValues = <?= json_encode($monthValues) ?>;
const methodLabels = <?= json_encode($methodLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const methodValues = <?= json_encode($methodValues) ?>;
const currency = value => '₱' + Number(value).toLocaleString('en-PH', {maximumFractionDigits: 0});
new Chart(document.getElementById('collectionTrend'), {type:'line',data:{labels:trendLabels,datasets:[{label:'Collections',data:trendValues,borderColor:'#2867ee',backgroundColor:'rgba(40,103,238,.10)',fill:true,tension:.36,borderWidth:3,pointRadius:3,pointHoverRadius:5,pointBackgroundColor:'#fff',pointBorderWidth:2}]},options:{responsive:true,maintainAspectRatio:false,interaction:{intersect:false,mode:'index'},plugins:{legend:{display:false},tooltip:{backgroundColor:'#10233f',padding:12,displayColors:false,callbacks:{label:ctx=>currency(ctx.raw)}}},scales:{x:{grid:{display:false},ticks:{color:'#8290a5',font:{family:'DM Sans'}}},y:{beginAtZero:true,grid:{color:'#edf1f7'},border:{display:false},ticks:{color:'#8290a5',callback:currency}}}}});
new Chart(document.getElementById('paymentMethods'), {type:'doughnut',data:{labels:methodLabels.length?methodLabels:['No payments yet'],datasets:[{data:methodValues.length?methodValues:[1],backgroundColor:['#2867ee','#27b9d6','#28b782','#f5b544','#8a73ef','#e66e88'],borderWidth:4,borderColor:'#fff',hoverOffset:5}]},options:{responsive:true,maintainAspectRatio:false,cutout:'72%',plugins:{legend:{position:'bottom',labels:{usePointStyle:true,pointStyle:'circle',padding:18,color:'#52627b',font:{family:'DM Sans',size:11}}},tooltip:{callbacks:{label:ctx=>methodValues.length?ctx.label+': '+currency(ctx.raw):'No recorded payments'}}}}});
</script>
<?php include __DIR__ . '/../../src/footer.php'; ?>
