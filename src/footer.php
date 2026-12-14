<?php
$root_url = "/SPEEDFAST/";
$footer_logged_in = isset($_SESSION['user_id']) && in_array($_SESSION['role'] ?? '', ['Admin', 'Cashier'], true);
$footer_brand = require __DIR__ . '/../app/config/brand.php';
?>
<footer class="sf-footer">
  <div class="sf-footer-inner">
    <div class="sf-footer-primary">
      <a href="<?= $root_url ?>index.php?page=home" class="sf-footer-brand" aria-label="RaySirPay home">
        <span class="sf-brand-mark" aria-hidden="true"><svg width="21" height="21" viewBox="0 0 24 24" fill="none"><path d="M13.2 2.5 5.8 13h5.1l-.5 8.5L18.5 10h-5.2l-.1-7.5Z" fill="currentColor" stroke="currentColor" stroke-linejoin="round"/></svg></span>
        <span class="sf-brand-copy"><span class="sf-brand-name">RaySirPay</span><span class="sf-brand-sub">SpeedFast Bindoy</span></span>
      </a>
      <p class="sf-footer-about">A simpler way to manage internet subscriptions, monthly billing, and payment records.</p>
      <div class="sf-footer-contact">
        <a href="mailto:<?= htmlspecialchars((string) $footer_brand['support_email'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $footer_brand['support_email'], ENT_QUOTES, 'UTF-8') ?></a>
        <a href="tel:<?= htmlspecialchars((string) $footer_brand['support_phone'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $footer_brand['support_phone'], ENT_QUOTES, 'UTF-8') ?></a>
        <span><?= htmlspecialchars((string) $footer_brand['office_hours'], ENT_QUOTES, 'UTF-8') ?></span>
      </div>
    </div>
    <nav aria-label="Footer: explore">
      <h3>Explore</h3>
      <div class="sf-footer-links">
        <a href="<?= $root_url ?>index.php?page=subscribe">Internet plans</a>
        <a href="<?= $root_url ?>index.php?page=track">Track application</a>
        <a href="<?= $root_url ?>index.php?page=about">About SpeedFast</a>
        <a href="<?= $root_url ?>index.php?page=about#contact">Contact us</a>
      </div>
    </nav>
    <nav aria-label="Footer: account">
      <h3>Account</h3>
      <div class="sf-footer-links">
        <?php if ($footer_logged_in): ?>
          <a href="<?= $root_url ?>modules/payments/index.php">Payment history</a>
          <a href="<?= $root_url ?>change-password.php">Change password</a>
          <a href="<?= $root_url ?>handlers/logout.php">Log out</a>
        <?php else: ?>
          <a href="<?= $root_url ?>index.php?page=subscribe">Apply for service</a>
          <a href="<?= $root_url ?>index.php?page=signin">Staff sign in</a>
          <a href="<?= $root_url ?>index.php?page=track">Track application</a>
        <?php endif; ?>
      </div>
    </nav>
  </div>
  <div class="sf-footer-bottom">
    <span>© <?= date('Y') ?> SpeedFast Bindoy. All rights reserved.</span>
    <span>Reliable connection. Clear transactions.</span>
  </div>
</footer>
</body>
</html>
