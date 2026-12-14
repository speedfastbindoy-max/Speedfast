<?php
/**
 * Public return page after a hosted checkout.
 *
 * The page never trusts return query parameters as proof of payment. It only
 * displays the local status maintained by verified webhooks.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/payments/bootstrap.php';

header('Cache-Control: no-store, max-age=0');

sf_expire_stale_checkouts($conn);

$reference = query_string('checkout');
$checkout = $reference !== '' ? sf_checkout_find_by_reference($conn, $reference) : null;
$status = $checkout ? (string) $checkout['status'] : 'unknown';
$meta = sf_checkout_status_meta($status);
$providerLabel = $checkout ? sf_gateway_label((string) $checkout['provider']) : '';

$icons = [
    'paid' => '✓',
    'pending' => '◷',
    'review' => '!',
    'failed' => '×',
    'expired' => '−',
    'cancelled' => '−',
    'unknown' => '?',
];

$page_title = $meta['heading'] . ' | RaySirPay';
$page_robots = 'noindex,nofollow';
$needs_sweetalert = false;
include __DIR__ . '/../src/header.php';
?>
<main class="sf-page sf-checkout-return-page" id="main-content">
  <div class="sf-page-inner">
    <section class="sf-checkout-return-card" <?php if ($checkout && !$meta['terminal']): ?>data-checkout-poll data-state="<?= htmlspecialchars($meta['state'], ENT_QUOTES, 'UTF-8') ?>" data-status-url="/SPEEDFAST/handlers/checkout_status.php?checkout=<?= rawurlencode((string) $checkout['reference_no']) ?>"<?php endif; ?>>
      <div class="sf-checkout-return-brand">
        <span class="sf-brand-mark" aria-hidden="true"><svg width="23" height="23" viewBox="0 0 24 24" fill="none"><path d="M13.2 2.5 5.8 13h5.1l-.5 8.5L18.5 10h-5.2l-.1-7.5Z" fill="currentColor" stroke="currentColor" stroke-linejoin="round"/></svg></span>
        <span class="sf-brand-copy"><span class="sf-brand-name">RaySirPay</span><span class="sf-brand-sub">SpeedFast Bindoy</span></span>
      </div>

      <span class="sf-checkout-return-icon <?= htmlspecialchars($meta['tone'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"><?= $icons[$meta['state']] ?? '?' ?></span>
      <span class="sf-status-chip <?= htmlspecialchars($meta['tone'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8') ?></span>
      <h1><?= htmlspecialchars($meta['heading'], ENT_QUOTES, 'UTF-8') ?></h1>
      <p class="sf-checkout-return-message" data-checkout-message><?= htmlspecialchars($meta['message'], ENT_QUOTES, 'UTF-8') ?></p>

      <?php if ($checkout): ?>
        <dl class="sf-checkout-return-meta">
          <div><dt>Payment reference</dt><dd><?= htmlspecialchars((string) $checkout['reference_no'], ENT_QUOTES, 'UTF-8') ?></dd></div>
          <div><dt>Provider</dt><dd><?= htmlspecialchars($providerLabel, ENT_QUOTES, 'UTF-8') ?></dd></div>
        </dl>
      <?php endif; ?>

      <div class="sf-checkout-return-actions">
        <a class="sf-btn sf-btn-primary" href="/SPEEDFAST/index.php?page=home">Return to SpeedFast</a>
        <?php if ($checkout && !$meta['terminal']): ?>
          <button type="button" class="sf-btn sf-btn-secondary" onclick="window.location.reload()">Check again</button>
        <?php endif; ?>
      </div>

      <p class="sf-checkout-return-note">Only verified payment-provider notifications can mark a payment as confirmed. If you need help, please contact SpeedFast Bindoy directly.</p>
    </section>
  </div>
</main>
<?php if ($checkout && !$meta['terminal']): ?>
<script>
(() => {
  const panel = document.querySelector('[data-checkout-poll]');
  if (!panel || !panel.dataset.statusUrl) return;
  const initialState = panel.dataset.state;
  const tick = async () => {
    try {
      const response = await fetch(panel.dataset.statusUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
      if (response.ok) {
        const data = await response.json();
        if (data.state && data.state !== initialState) {
          window.location.reload();
          return;
        }
      }
    } catch (error) {
      // A transient network error should not stop status checks.
    }
    window.setTimeout(tick, 5000);
  };
  window.setTimeout(tick, 4000);
})();
</script>
<?php endif; ?>
<?php include __DIR__ . '/../src/footer.php'; ?>
