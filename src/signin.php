<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (isset($_SESSION['user_id']) && in_array($_SESSION['role'] ?? '', ['Admin', 'Cashier'], true)) {
    $landing = ($_SESSION['role'] === 'Admin')
        ? '/SPEEDFAST/modules/accounts/dashboard.php'
        : '/SPEEDFAST/index.php?page=pay';
    header('Location: ' . $landing);
    exit();
}

require_once __DIR__ . '/../config/csrf.php';

$page_title = 'Staff sign-in | RaySirPay';
$page_description = 'Sign in to the RaySirPay staff workspace to manage customer accounts, billing, and payments for SpeedFast Bindoy.';
$page_robots = 'noindex,nofollow';
$needs_sweetalert = false;

include __DIR__ . '/header.php';
?>
<main id="main-content" class="sf-login-shell">
  <section class="sf-login-card sf-reveal sf-reveal-scale" aria-labelledby="login-heading">
    <div class="sf-login-logo" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none"><path d="M13.2 2.5 5.8 13h5.1l-.5 8.5L18.5 10h-5.2l-.1-7.5Z" fill="currentColor" stroke="currentColor" stroke-linejoin="round"/></svg></div>
    <span class="sf-eyebrow">Staff workspace</span>
    <h1 id="login-heading">Welcome back.</h1>
    <p class="sf-login-subtitle">Sign in to manage customer accounts, billing, and payment transactions for SpeedFast Bindoy.</p>

    <div id="serverAlert" class="sf-login-alert" role="status" hidden></div>

    <?php if (!empty($_SESSION['login_error'])): ?>
      <div class="sf-login-alert error" role="alert"><?= htmlspecialchars($_SESSION['login_error'], ENT_QUOTES, 'UTF-8') ?></div>
      <?php unset($_SESSION['login_error']); ?>
    <?php endif; ?>

    <form id="loginForm" method="post" action="/SPEEDFAST/handlers/login_process.php">
      <div class="sf-field">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" placeholder="Enter your staff username" autocomplete="username" maxlength="50" required autofocus>
      </div>

      <div class="sf-field">
        <label for="password">Password</label>
        <div class="sf-password-wrap">
          <input type="password" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
          <button type="button" class="sf-password-toggle" data-password-toggle="password" data-label-show="Show" data-label-hide="Hide">Show</button>
        </div>
      </div>

      <button type="submit" id="submitBtn" class="sf-btn sf-btn-primary">Sign in securely <span aria-hidden="true">→</span></button>
    </form>

    <div class="sf-login-foot">Authorized personnel only · RaySirPay transaction system</div>
  </section>
</main>
<?php include __DIR__ . '/footer.php'; ?>
