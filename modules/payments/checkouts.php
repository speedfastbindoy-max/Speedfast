<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../config/csrf.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: /SPEEDFAST/index.php?page=signin");
    exit();
}
if (!in_array($_SESSION['role'] ?? '', ['Admin', 'Cashier'], true)) {
    http_response_code(403);
    exit('You do not have permission to view this page.');
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/payments/bootstrap.php';

sf_expire_stale_checkouts($conn);

$search = query_string('search');
$statusFilter = query_string('status');
$providerFilter = strtolower(query_string('provider'));
$createdId = filter_input(INPUT_GET, 'created', FILTER_VALIDATE_INT) ?: 0;

$allowedStatuses = array_keys(sf_checkout_status_map());
if ($statusFilter !== '' && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
$providerLabels = [];
foreach (sf_gateway_registry() as $key => $meta) {
    $providerLabels[$key] = $meta['label'];
}
if ($providerFilter !== '' && !isset($providerLabels[$providerFilter])) {
    $providerFilter = '';
}

$where = [];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = '(oc.reference_no LIKE ? OR c.full_name LIKE ? OR a.account_number LIKE ?)';
    $wildcard = '%' . $search . '%';
    $params[] = $wildcard;
    $params[] = $wildcard;
    $params[] = $wildcard;
    $types .= 'sss';
}
if ($statusFilter !== '') {
    $where[] = 'oc.status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}
if ($providerFilter !== '') {
    $where[] = 'oc.provider = ?';
    $params[] = $providerFilter;
    $types .= 's';
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$checkoutSql = "
    SELECT
        oc.checkout_id,
        oc.bill_id,
        oc.provider,
        oc.reference_no,
        oc.checkout_url,
        oc.amount,
        oc.currency,
        oc.status,
        oc.payment_id,
        oc.created_at,
        oc.updated_at,
        oc.expires_at,
        oc.paid_at,
        oc.failure_reason,
        a.account_number,
        c.full_name AS customer_name,
        u.full_name AS creator_name,
        pr.receipt_number
    FROM online_checkouts oc
    JOIN bills b ON oc.bill_id = b.bill_id
    JOIN accounts a ON b.account_id = a.account_id
    JOIN customers c ON a.customer_id = c.customer_id
    LEFT JOIN users u ON oc.created_by = u.user_id
    LEFT JOIN payment_receipts pr ON oc.payment_id = pr.payment_id
    {$whereSql}
    ORDER BY oc.created_at DESC, oc.checkout_id DESC
    LIMIT 200
";
$stmt = $conn->prepare($checkoutSql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$checkouts = $stmt->get_result();
$checkoutCount = $checkouts->num_rows;

$summary = $conn->query(
    "SELECT
        COALESCE(SUM(status = 'pending'), 0) AS pending_count,
        COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending_amount,
        COALESCE(SUM(status = 'review'), 0) AS review_count
     FROM online_checkouts"
)->fetch_assoc();

$onlineSummary = $conn->query(
    "SELECT COUNT(*) AS payment_count, COALESCE(SUM(amount_paid), 0) AS collected
     FROM payments WHERE payment_source = 'online'"
)->fetch_assoc();

$availableGateways = sf_available_gateways();

$page_title = 'Online Checkouts';
include __DIR__ . '/../../src/header.php';
?>

<main class="sf-page sf-payments-page" id="main-content">
  <div class="sf-page-inner">
    <section class="sf-page-heading">
      <div>
        <span class="sf-eyebrow">Online payment links</span>
        <h1>Online checkouts</h1>
        <p>Create, share, and monitor hosted payment links. Payments are only confirmed by verified gateway webhooks.</p>
      </div>
      <div class="sf-heading-actions">
        <a href="/SPEEDFAST/index.php?page=pay" class="sf-btn sf-btn-primary">Create payment link <span aria-hidden="true">→</span></a>
        <a href="/SPEEDFAST/modules/payments/index.php" class="sf-btn sf-btn-secondary">Payment history</a>
      </div>
    </section>

    <?php if ($availableGateways): ?>
      <div class="sf-online-gateway-strip">
        <span class="sf-online-gateway-strip-label">Ready to accept online payments</span>
        <?php foreach ($availableGateways as $gatewayKey => $gatewayLabel): ?>
          <span class="sf-status-chip success"><span></span><?= htmlspecialchars($gatewayLabel, ENT_QUOTES, 'UTF-8') ?></span>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="sf-inline-alert warning" role="status">
        <span aria-hidden="true">!</span>
        <div><strong>No online gateway is configured yet.</strong> Add Stripe, PayMongo, or Xendit credentials to <code>.env</code>. Manual cashiering continues to work normally.</div>
      </div>
    <?php endif; ?>

    <section class="sf-metric-grid" aria-label="Online checkout summary">
      <article class="sf-metric-card">
        <div class="sf-metric-top"><span class="sf-metric-label">Pending links</span><span class="sf-metric-icon blue" aria-hidden="true">◷</span></div>
        <strong><?= number_format((int) ($summary['pending_count'] ?? 0)) ?></strong>
        <span class="sf-metric-foot">₱<?= number_format((float) ($summary['pending_amount'] ?? 0), 2) ?> waiting for payment</span>
      </article>
      <article class="sf-metric-card sf-metric-highlight">
        <div class="sf-metric-top"><span class="sf-metric-label">Online collected</span><span class="sf-metric-icon green" aria-hidden="true">✓</span></div>
        <strong class="sf-metric-money">₱<?= number_format((float) ($onlineSummary['collected'] ?? 0), 2) ?></strong>
        <span class="sf-metric-foot"><?= number_format((int) ($onlineSummary['payment_count'] ?? 0)) ?> confirmed online payment<?= (int) ($onlineSummary['payment_count'] ?? 0) === 1 ? '' : 's' ?></span>
      </article>
      <article class="sf-metric-card">
        <div class="sf-metric-top"><span class="sf-metric-label">Needs review</span><span class="sf-metric-icon amber" aria-hidden="true">!</span></div>
        <strong><?= number_format((int) ($summary['review_count'] ?? 0)) ?></strong>
        <span class="sf-metric-foot">Check for overpayments or mismatches</span>
      </article>
    </section>

    <form method="GET" class="sf-filter-bar" role="search">
      <div class="sf-filter-grid">
        <div class="sf-field">
          <label for="checkoutSearch">Search</label>
          <input id="checkoutSearch" type="search" name="search" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Reference, customer, or account number">
        </div>
        <div class="sf-field">
          <label for="checkoutStatus">Status</label>
          <select id="checkoutStatus" name="status">
            <option value="">All statuses</option>
            <?php foreach (sf_checkout_status_map() as $key => $meta): ?>
              <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="sf-field">
          <label for="checkoutProvider">Provider</label>
          <select id="checkoutProvider" name="provider">
            <option value="">All providers</option>
            <?php foreach ($providerLabels as $key => $label): ?>
              <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" <?= $providerFilter === $key ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="sf-filter-actions">
          <button type="submit" class="sf-btn sf-btn-primary">Filter</button>
          <?php if ($search !== '' || $statusFilter !== '' || $providerFilter !== ''): ?>
            <a href="/SPEEDFAST/modules/payments/checkouts.php" class="sf-btn sf-btn-ghost">Clear</a>
          <?php endif; ?>
        </div>
      </div>
    </form>

    <section class="sf-panel">
      <div class="sf-panel-heading">
        <div>
          <h2 class="sf-panel-title">Payment links</h2>
          <p class="sf-panel-subtitle">Share only the hosted payment URL. Never collect card details through chat or email.</p>
        </div>
        <span class="sf-record-count"><?= number_format($checkoutCount) ?> shown</span>
      </div>

      <div class="sf-table-scroll">
        <table class="sf-data-table">
          <caption class="sr-only">Online checkout payment links</caption>
          <thead>
            <tr>
              <th>Reference</th>
              <th>Customer</th>
              <th>Amount</th>
              <th>Status</th>
              <th>Created</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($checkoutCount > 0): ?>
              <?php while ($row = $checkouts->fetch_assoc()): ?>
                <?php
                $meta = sf_checkout_status_meta((string) $row['status']);
                $providerLabel = $providerLabels[$row['provider']] ?? ucfirst((string) $row['provider']);
                $canCancel = in_array($row['status'], ['pending', 'failed'], true);
                $canShare = $row['status'] === 'pending' && !empty($row['checkout_url']);
                $isNew = $createdId > 0 && (int) $row['checkout_id'] === $createdId;
                ?>
                <tr id="checkout-<?= (int) $row['checkout_id'] ?>" class="sf-checkout-row<?= $isNew ? ' is-new' : '' ?>">
                  <td>
                    <span class="sf-table-primary"><?= htmlspecialchars((string) $row['reference_no'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="sf-table-secondary"><?= htmlspecialchars($providerLabel, ENT_QUOTES, 'UTF-8') ?> · Bill #<?= (int) $row['bill_id'] ?></span>
                  </td>
                  <td>
                    <span class="sf-table-primary"><?= htmlspecialchars((string) $row['customer_name'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="sf-table-secondary"><?= htmlspecialchars((string) $row['account_number'], ENT_QUOTES, 'UTF-8') ?></span>
                  </td>
                  <td><strong class="sf-money-positive">₱<?= number_format((float) $row['amount'], 2) ?></strong></td>
                  <td>
                    <span class="sf-status-chip <?= htmlspecialchars($meta['tone'], ENT_QUOTES, 'UTF-8') ?>"><span></span><?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if (!empty($row['failure_reason'])): ?>
                      <span class="sf-table-secondary sf-checkout-reason"><?= htmlspecialchars((string) $row['failure_reason'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="sf-table-primary"><?= date('M d, Y', strtotime((string) $row['created_at'])) ?></span>
                    <span class="sf-table-secondary">
                      <?= htmlspecialchars($row['creator_name'] ?? 'Former user', ENT_QUOTES, 'UTF-8') ?>
                      <?php if (!empty($row['expires_at']) && $row['status'] === 'pending'): ?>
                        · expires <?= date('M d, g:i A', strtotime((string) $row['expires_at'])) ?>
                      <?php endif; ?>
                    </span>
                  </td>
                  <td>
                    <div class="sf-table-actions">
                      <?php if ($canShare): ?>
                        <a class="sf-row-action" href="<?= htmlspecialchars((string) $row['checkout_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">Open link</a>
                        <button type="button" class="sf-row-action sf-row-action-button" data-copy="<?= htmlspecialchars((string) $row['checkout_url'], ENT_QUOTES, 'UTF-8') ?>">Copy link</button>
                      <?php endif; ?>
                      <?php if (!empty($row['receipt_number'])): ?>
                        <a class="sf-row-action" href="/SPEEDFAST/modules/billing/receipt.php?receipt_no=<?= urlencode((string) $row['receipt_number']) ?>">View receipt</a>
                      <?php elseif (!empty($row['payment_id'])): ?>
                        <span class="sf-table-secondary">Payment #<?= (int) $row['payment_id'] ?></span>
                      <?php endif; ?>
                      <?php if ($canCancel): ?>
                        <form method="POST" action="/SPEEDFAST/handlers/checkout_cancel.php" class="sf-inline-form" onsubmit="return confirm('Cancel this payment link? The customer will no longer be able to use it.');">
                          <?= csrf_field() ?>
                          <input type="hidden" name="checkout_id" value="<?= (int) $row['checkout_id'] ?>">
                          <button type="submit" class="sf-row-action sf-row-action-button danger">Cancel</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr>
                <td colspan="6">
                  <div class="sf-empty-state">
                    <span>₱</span>
                    <strong>No online checkouts found</strong>
                    <p><?= $search !== '' || $statusFilter !== '' || $providerFilter !== '' ? 'Try a different search, status, or provider.' : 'Create a payment link from the Process Payment page to get started.' ?></p>
                    <?php if ($search !== '' || $statusFilter !== '' || $providerFilter !== ''): ?>
                      <a href="/SPEEDFAST/modules/payments/checkouts.php" class="sf-btn sf-btn-ghost sf-btn-sm">Clear filters</a>
                    <?php else: ?>
                      <a href="/SPEEDFAST/index.php?page=pay" class="sf-btn sf-btn-primary sf-btn-sm">Create payment link</a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <div class="sf-table-footer">
        <span>Showing up to 200 recent payment links</span>
        <span>Amounts in Philippine pesos</span>
      </div>
    </section>

    <?php if (($_SESSION['role'] ?? '') === 'Admin'): ?>
      <details class="sf-panel sf-webhook-help">
        <summary>Webhook endpoints for gateway setup</summary>
        <div class="sf-webhook-help-body">
          <p>Register these exact URLs in each gateway dashboard. Store the gateway's signing secret or callback token in <code>.env</code>. Webhook endpoints verify every request before changing a payment record.</p>
          <?php if ($availableGateways): ?>
            <ul class="sf-webhook-list">
              <?php foreach ($availableGateways as $gatewayKey => $gatewayLabel): ?>
                <li>
                  <strong><?= htmlspecialchars($gatewayLabel, ENT_QUOTES, 'UTF-8') ?></strong>
                  <code><?= htmlspecialchars(sf_payment_webhook_url($gatewayKey), ENT_QUOTES, 'UTF-8') ?></code>
                  <button type="button" class="sf-row-action sf-row-action-button" data-copy="<?= htmlspecialchars(sf_payment_webhook_url($gatewayKey), ENT_QUOTES, 'UTF-8') ?>">Copy</button>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <p class="sf-field-hint">Configure a gateway first to generate its webhook endpoint.</p>
          <?php endif; ?>
        </div>
      </details>
    <?php endif; ?>
  </div>
</main>

<script>
document.querySelectorAll('[data-copy]').forEach(function (button) {
  button.addEventListener('click', async function () {
    const text = button.getAttribute('data-copy') || '';
    const original = button.textContent;
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
      } else {
        const area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', 'readonly');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        document.execCommand('copy');
        document.body.removeChild(area);
      }
      button.textContent = 'Copied';
      window.setTimeout(function () { button.textContent = original; }, 1600);
    } catch (error) {
      window.prompt('Copy this link:', text);
    }
  });
});

const newCheckoutRow = document.querySelector('.sf-checkout-row.is-new');
if (newCheckoutRow) {
  newCheckoutRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
</script>

<?php if (isset($_SESSION['success_msg'])): $successMessage = $_SESSION['success_msg']; ?>
<script>Swal.fire({icon:'success',title:'Done',text:<?= json_encode($successMessage, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,confirmButtonColor:'#2867ee'});</script>
<?php unset($_SESSION['success_msg']); endif; ?>
<?php if (isset($_SESSION['error_msg'])): $errorMessage = $_SESSION['error_msg']; ?>
<script>Swal.fire({icon:'error',title:'Unable to continue',text:<?= json_encode($errorMessage, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,confirmButtonColor:'#2867ee'});</script>
<?php unset($_SESSION['error_msg']); endif; ?>
<?php include __DIR__ . '/../../src/footer.php'; ?>
