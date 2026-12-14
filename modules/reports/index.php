<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../config/csrf.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: /SPEEDFAST/index.php?page=signin");
    exit();
}
if (!in_array($_SESSION['role'] ?? '', ['Admin'], true)) {
    http_response_code(403);
    exit('You do not have permission to view this page.');
}

require_once __DIR__ . '/../../config/db.php';
$page_title = 'Management Reports';
include __DIR__ . '/../../src/header.php';
?>
<main class="sf-page" id="main-content">
  <div class="sf-page-inner">
    <section class="sf-page-heading">
      <div>
        <span class="sf-eyebrow">Business intelligence</span>
        <h1>Management reports</h1>
        <p>Open a report engine to review revenue, overdue balances, or system activity.</p>
      </div>
      <div class="sf-heading-actions">
        <a href="/SPEEDFAST/modules/accounts/dashboard.php" class="sf-btn sf-btn-ghost">← Back to dashboard</a>
      </div>
    </section>

    <section class="sf-report-grid" aria-label="Available reports">
      <article class="sf-report-card">
        <div class="sf-report-card-body">
          <span class="sf-report-icon blue" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8c-1.66 0-3 .9-3 2s1.34 2 3 2 3 .9 3 2-1.34 2-3 2"/><path d="M12 6v12M12 4v2M12 18v2"/><circle cx="12" cy="12" r="9"/></svg>
          </span>
          <h3>Monthly revenue</h3>
          <p>Track collections by payment method, transaction volume, and average ticket size for any month.</p>
        </div>
        <div class="sf-report-card-actions">
          <a href="/SPEEDFAST/modules/reports/sales_report.php" class="sf-btn sf-btn-primary">Open revenue report</a>
        </div>
      </article>

      <article class="sf-report-card">
        <div class="sf-report-card-body">
          <span class="sf-report-icon amber" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/><path d="M12 9v4M12 17h.01"/></svg>
          </span>
          <h3>Delinquency &amp; arrears</h3>
          <p>Review outstanding balances, overdue days, and customer contact details for follow-up.</p>
        </div>
        <div class="sf-report-card-actions">
          <a href="/SPEEDFAST/modules/reports/arrears_report.php" class="sf-btn sf-btn-secondary">Open arrears report</a>
        </div>
      </article>

      <article class="sf-report-card">
        <div class="sf-report-card-body">
          <span class="sf-report-icon rose" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
          </span>
          <h3>Security &amp; audit trail</h3>
          <p>Inspect approvals, rejections, payments, deactivations, and other recorded staff activity.</p>
        </div>
        <div class="sf-report-card-actions">
          <a href="/SPEEDFAST/modules/reports/audit_report.php" class="sf-btn sf-btn-secondary">Open audit trail</a>
        </div>
      </article>
    </section>
  </div>
</main>

<?php include __DIR__ . '/../../src/footer.php'; ?>
