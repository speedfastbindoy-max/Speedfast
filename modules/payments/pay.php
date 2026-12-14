<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../config/helpers.php';
if (!is_logged_in()) {
    redirect(base_url() . 'index.php?page=signin');
}
if (!in_array($_SESSION['role'] ?? '', ['Admin', 'Cashier'], true)) {
    redirect(base_url() . 'index.php?page=signin');
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/payments/bootstrap.php';

if (!empty($_SESSION['search_result']['bill_id'])) $_SESSION['payment_nonce'] = bin2hex(random_bytes(32));

$onlineGateways = sf_available_gateways();
$pendingOnlineCheckouts = [];

if (!empty($_SESSION['search_result']['bill_id'])) {
    sf_expire_stale_checkouts($conn);
    $selectedBillId = (int) $_SESSION['search_result']['bill_id'];
    $stmt = $conn->prepare(
        "SELECT checkout_id, provider, reference_no, checkout_url, amount, status, created_at, expires_at
         FROM online_checkouts
         WHERE bill_id = ? AND status = 'pending'
         ORDER BY checkout_id DESC
         LIMIT 5"
    );
    $stmt->bind_param('i', $selectedBillId);
    $stmt->execute();
    $pendingResult = $stmt->get_result();
    while ($pendingRow = $pendingResult->fetch_assoc()) {
        $pendingOnlineCheckouts[] = $pendingRow;
    }
    $stmt->close();
}

$page_title = 'Process Payment';
include __DIR__ . '/../../src/header.php';
?>
<main class="sf-page sf-payment-page" id="main-content"><div class="sf-page-inner">
  <section class="sf-page-heading"><div><span class="sf-eyebrow">Cashiering workspace</span><h1>Process a payment</h1><p>Find a subscriber's bill, verify the amount, and record the transaction securely.</p></div><a href="/SPEEDFAST/modules/payments/index.php" class="sf-btn sf-btn-secondary">Payment history <span aria-hidden="true">↗</span></a></section>

  <section class="sf-payment-layout">
    <article class="sf-panel sf-payment-search-panel"><div class="sf-panel-heading"><div><h2>Find customer bill</h2><p>Search using a customer name or account number.</p></div><span class="sf-step-number">01</span></div>
      <form method="POST" action="/SPEEDFAST/handlers/payment_process.php" class="sf-payment-search-form">
        <?= csrf_field() ?>
        <label class="sf-search-field"><span aria-hidden="true">⌕</span><input type="search" name="search_query" placeholder="e.g. Maria Santos or ACC-2026-12345" aria-label="Search customer or account number" required maxlength="150" autocomplete="off"></label>
        <button type="submit" name="action" value="search" class="sf-btn sf-btn-primary">Search bills <span aria-hidden="true">→</span></button>
      </form>
      <div class="sf-helper-note"><span aria-hidden="true">ⓘ</span><p>Only record a payment after cash is received or a bank/digital transaction has been verified by authorized personnel.</p></div>
    </article>

    <?php if (isset($_SESSION['search_result'])): $data = $_SESSION['search_result']; ?>
    <article class="sf-panel sf-payment-result-panel"><div class="sf-panel-heading"><div><span class="sf-eyebrow">Selected account</span><h2>Payment details</h2></div><span class="sf-step-number">02</span></div>
      <div class="sf-customer-summary"><div class="sf-avatar" aria-hidden="true"><?= htmlspecialchars(strtoupper(substr($data['full_name'] ?? 'C', 0, 1))) ?></div><div class="sf-customer-summary-copy"><strong><?= htmlspecialchars($data['full_name'] ?? 'Customer') ?></strong><span>Account <?= htmlspecialchars($data['account_number'] ?? '—') ?></span><small>Bill #<?= (int) ($data['bill_id'] ?? 0) ?></small></div></div>
      <?php if (!empty($data['bill_id']) && (float) $data['remaining_balance'] > 0):
        $daysOverdue = (int) $data['days_overdue'];
        $daysSinceBilled = (int) $data['days_since_billed'];
        $daysRemaining = max(0, 30 - $daysSinceBilled);
      ?>
      <div class="sf-bill-meta"><div><span>Bill date</span><strong><?= date('M d, Y', strtotime($data['bill_date'])) ?></strong></div><div><span>Due date</span><strong><?= date('M d, Y', strtotime($data['due_date'])) ?></strong></div></div>
      <?php if ($daysOverdue > 0): ?><div class="sf-payment-alert overdue"><span>!</span><div><strong>Payment overdue</strong><small>This bill is overdue by <?= $daysOverdue ?> day(s).</small></div></div>
      <?php else: ?><div class="sf-payment-alert due"><span>◷</span><div><strong>Payment due soon</strong><small>Due in <?= $daysRemaining ?> day(s) or less.</small></div></div><?php endif; ?>
      <div class="sf-balance-card"><span>Outstanding balance</span><strong>₱<?= number_format((float) $data['remaining_balance'], 2) ?></strong><small>PHP · Philippine peso</small></div>
      <form action="/SPEEDFAST/handlers/payment_process.php" method="POST" class="sf-payment-form">
        <?= csrf_field() ?><input type="hidden" name="bill_id" value="<?= (int) $data['bill_id'] ?>"><input type="hidden" name="payment_nonce" value="<?= htmlspecialchars($_SESSION['payment_nonce'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        <div class="sf-form-row"><label for="amount" class="sf-label">Amount to pay <span>(PHP)</span></label><div class="sf-currency-input"><span>₱</span><input id="amount" type="number" min="0.01" step="0.01" name="amount" placeholder="0.00" max="<?= number_format((float) $data['remaining_balance'], 2, '.', '') ?>" required></div><small>Maximum payment: ₱<?= number_format((float) $data['remaining_balance'], 2) ?></small></div>
        <div class="sf-form-row"><label for="payment_method" class="sf-label">Payment method</label><select id="payment_method" name="payment_method" required><option value="Cash">Cash</option><option value="Bank Transfer">Bank transfer (verified)</option><option value="GCash QR Ph">GCash QR Ph (verified)</option><option value="Maya QR Ph">Maya QR Ph (verified)</option></select><small>Digital payments must be verified before recording.</small></div>
        <div class="sf-form-row"><label for="reference_no" class="sf-label">Reference number <span>(optional)</span></label><input id="reference_no" type="text" name="reference_no" maxlength="100" placeholder="e.g. GCash ref or bank transaction no." autocomplete="off"><small>Useful for matching cashiered digital payments to their source transaction.</small></div>
        <button type="submit" name="action" value="pay" class="sf-btn sf-btn-primary sf-process-button" id="payBtn"><span aria-hidden="true">✓</span> <span id="payBtnText">Confirm and record payment</span> <span id="payBtnSpinner" class="loading loading-spinner hidden"></span></button>
      </form>

      <section class="sf-online-payment-box" aria-labelledby="onlinePaymentHeading">
        <div class="sf-online-payment-head">
          <div>
            <span class="sf-eyebrow">Or collect online</span>
            <h3 id="onlinePaymentHeading">Send a hosted payment link</h3>
            <p>Create a secure link for the customer to pay on the provider's page. The payment is recorded automatically after a verified webhook.</p>
          </div>
          <span class="sf-online-verified-badge"><span aria-hidden="true">✓</span> Webhook verified</span>
        </div>

        <?php if ($onlineGateways): ?>
          <form method="POST" action="/SPEEDFAST/handlers/checkout_create.php" class="sf-online-payment-form">
            <?= csrf_field() ?>
            <input type="hidden" name="bill_id" value="<?= (int) $data['bill_id'] ?>">
            <div class="sf-online-payment-grid">
              <div class="sf-form-row">
                <label for="online_provider" class="sf-label">Payment provider</label>
                <select id="online_provider" name="provider" required>
                  <?php foreach ($onlineGateways as $gatewayKey => $gatewayLabel): ?>
                    <option value="<?= htmlspecialchars($gatewayKey, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($gatewayLabel, ENT_QUOTES, 'UTF-8') ?></option>
                  <?php endforeach; ?>
                </select>
                <small>Only providers with API and webhook credentials are shown.</small>
              </div>
              <div class="sf-form-row">
                <label for="online_amount" class="sf-label">Amount to collect <span>(PHP)</span></label>
                <input id="online_amount" type="number" name="amount" min="0.01" step="0.01" max="<?= number_format((float) $data['remaining_balance'], 2, '.', '') ?>" value="<?= number_format((float) $data['remaining_balance'], 2, '.', '') ?>" required>
                <small>You can create a partial-payment link up to the outstanding balance.</small>
              </div>
            </div>
            <button type="submit" class="sf-btn sf-btn-secondary sf-online-create-button"><span aria-hidden="true">↗</span> Create payment link</button>
            <p class="sf-online-payment-note">You will get a copyable checkout URL on the next screen. Share it only with the customer named on this bill.</p>
          </form>
        <?php else: ?>
          <div class="sf-online-unavailable">
            <span aria-hidden="true">ⓘ</span>
            <p>Online payment links are not available yet. Ask an administrator to configure Stripe, PayMongo, or Xendit credentials. Manual cashiering continues to work normally.</p>
          </div>
        <?php endif; ?>

        <?php if ($pendingOnlineCheckouts): ?>
          <div class="sf-online-pending">
            <strong>Open payment links for this bill</strong>
            <ul>
              <?php foreach ($pendingOnlineCheckouts as $pending): ?>
                <li>
                  <div>
                    <span class="sf-online-pending-ref"><?= htmlspecialchars((string) $pending['reference_no'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="sf-table-secondary"><?= htmlspecialchars(sf_gateway_label((string) $pending['provider']), ENT_QUOTES, 'UTF-8') ?> · ₱<?= number_format((float) $pending['amount'], 2) ?> · <?= date('M d, g:i A', strtotime((string) $pending['created_at'])) ?></span>
                  </div>
                  <div class="sf-online-pending-actions">
                    <?php if (!empty($pending['checkout_url'])): ?>
                      <a class="sf-row-action" href="<?= htmlspecialchars((string) $pending['checkout_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">Open</a>
                      <button type="button" class="sf-row-action sf-row-action-button" data-copy="<?= htmlspecialchars((string) $pending['checkout_url'], ENT_QUOTES, 'UTF-8') ?>">Copy</button>
                    <?php endif; ?>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>
      </section>
      <?php else: ?><div class="sf-paid-state"><span>✓</span><strong>No outstanding balance</strong><p>No unpaid balance was found for this selected bill.</p></div><?php endif; ?>
    </article>
    <?php unset($_SESSION['search_result']); else: ?>
    <aside class="sf-panel sf-payment-empty"><div class="sf-empty-illustration" aria-hidden="true"><span>₱</span><i>✓</i></div><h2>Ready when you are</h2><p>Search for a customer to see their bill, due date, and outstanding balance here.</p><div class="sf-empty-checks"><span><b>✓</b> Verify account details</span><span><b>✓</b> Confirm payment method</span><span><b>✓</b> Issue a receipt</span></div></aside>
    <?php endif; ?>
  </section>
</div></main>
<script>
const payBtn = document.getElementById('payBtn');
if (payBtn) {
    payBtn.addEventListener('click', function() {
        this.disabled = true;
        this.style.opacity = '0.7';
        this.innerHTML = '<span>✓</span> Processing payment...';
    });
}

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
            window.prompt('Copy this payment link:', text);
        }
    });
});
</script>
<?php if (isset($_SESSION['success_msg'])): $successMessage = $_SESSION['success_msg']; $receiptNumber = $_SESSION['receipt_no'] ?? ''; ?>
<script>Swal.fire({icon:'success',title:'Payment recorded',text:<?= json_encode($successMessage, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,confirmButtonColor:'#2867ee',confirmButtonText:'Print receipt',showCancelButton:true,cancelButtonText:'Close'}).then(result=>{if(result.isConfirmed){window.open('/SPEEDFAST/modules/billing/receipt.php?receipt_no='+encodeURIComponent(<?= json_encode($receiptNumber) ?>),'_blank','noopener');}});</script>
<?php unset($_SESSION['success_msg'], $_SESSION['receipt_no']); endif; ?>
<?php if (isset($_SESSION['error_msg'])): $errorMessage = $_SESSION['error_msg']; ?>
<script>Swal.fire({icon:'error',title:'Unable to continue',text:<?= json_encode($errorMessage, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,confirmButtonColor:'#2867ee'});</script>
<?php unset($_SESSION['error_msg']); endif; ?>
<?php include __DIR__ . '/../../src/footer.php'; ?>
