<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/csrf.php';

$current_page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : 'home';
$base_url = '/SPEEDFAST/';
$is_logged_in = isset($_SESSION['user_id']) && in_array($_SESSION['role'] ?? '', ['Admin', 'Cashier'], true);
$is_admin = $is_logged_in && $_SESSION['role'] === 'Admin';
$request_path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
$nav_active = static function (string $needle) use ($request_path, $current_page): string {
    if ($needle === 'home') {
        $is_home_path = basename($request_path) === 'index.php'
            || $request_path === ''
            || substr($request_path, -1) === '/';
        return $current_page === 'home' && $is_home_path && strpos($request_path, '/modules/') === false
            ? ' is-active'
            : '';
    }
    if (in_array($needle, ['about', 'subscribe', 'signin', 'track'], true)) {
        return $current_page === $needle ? ' is-active' : '';
    }
    return strpos($request_path, $needle) !== false ? ' is-active' : '';
};

$asset_url = static function (string $relative): string {
    $file = __DIR__ . '/../' . ltrim($relative, '/');
    $version = is_file($file) ? (string) filemtime($file) : '1';
    return '/SPEEDFAST/' . ltrim($relative, '/') . '?v=' . $version;
};

$page_title = $page_title ?? 'RaySirPay | SpeedFast Bindoy';
$page_description = $page_description ?? 'RaySirPay by SpeedFast Bindoy keeps fiber internet subscriptions, monthly billing, and payment records simple and transparent.';
$page_robots = $page_robots ?? ($is_logged_in ? 'noindex,nofollow' : 'index,follow');
$needs_sweetalert = $needs_sweetalert ?? true;

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? '';
$request_uri = $_SERVER['REQUEST_URI'] ?? '/SPEEDFAST/';
$canonical_url = (!$is_logged_in && $host !== '') ? $scheme . '://' . $host . $request_uri : '';
$og_image = $host !== '' ? $scheme . '://' . $host . '/SPEEDFAST/assets/images/new-1400.jpg' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#102958">
  <script>document.documentElement.classList.add('js');</script>
  <title><?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') ?></title>
  <meta name="description" content="<?= htmlspecialchars($page_description, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="robots" content="<?= htmlspecialchars($page_robots, ENT_QUOTES, 'UTF-8') ?>">
  <?php if ($canonical_url !== ''): ?><link rel="canonical" href="<?= htmlspecialchars($canonical_url, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="RaySirPay | SpeedFast Bindoy">
  <meta property="og:title" content="<?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:description" content="<?= htmlspecialchars($page_description, ENT_QUOTES, 'UTF-8') ?>">
  <?php if ($canonical_url !== ''): ?><meta property="og:url" content="<?= htmlspecialchars($canonical_url, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
  <?php if ($og_image !== ''): ?><meta property="og:image" content="<?= htmlspecialchars($og_image, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
  <meta name="twitter:card" content="summary_large_image">

  <link rel="icon" type="image/svg+xml" href="/SPEEDFAST/assets/images/favicon.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="<?= $asset_url('assets/css/output.css') ?>">
  <link rel="stylesheet" href="<?= $asset_url('assets/css/modern-ui.css') ?>">
  <link rel="stylesheet" href="<?= $asset_url('assets/css/ui-polish.css') ?>">
  <?php if ($needs_sweetalert): ?>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js"></script>
  <?php endif; ?>
  <script src="<?= $asset_url('assets/js/app.js') ?>" defer></script>
</head>
<body>
<a class="sf-skip-link" href="#main-content">Skip to main content</a>
<header class="sf-navbar">
  <a href="/SPEEDFAST/index.php?page=home" class="sf-brand" aria-label="RaySirPay home">
    <span class="sf-brand-mark" aria-hidden="true"><svg width="23" height="23" viewBox="0 0 24 24" fill="none"><path d="M13.2 2.5 5.8 13h5.1l-.5 8.5L18.5 10h-5.2l-.1-7.5Z" fill="currentColor" stroke="currentColor" stroke-linejoin="round"/></svg></span>
    <span class="sf-brand-copy"><span class="sf-brand-name">RaySirPay</span><span class="sf-brand-sub">SpeedFast Bindoy</span></span>
  </a>
  <button class="sf-menu-toggle" type="button" aria-label="Open navigation menu" aria-expanded="false" aria-controls="sfNav" data-nav-toggle>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
  </button>
  <nav aria-label="Main navigation">
    <ul class="sf-nav-links" id="sfNav">
      <li><a class="<?= $nav_active('home') ?>" href="/SPEEDFAST/index.php?page=home">Home</a></li>
      <?php if (!$is_logged_in): ?>
        <li><a class="<?= $nav_active('about') ?>" href="/SPEEDFAST/index.php?page=about">About</a></li>
        <li><a class="<?= $nav_active('track') ?>" href="/SPEEDFAST/index.php?page=track">Track application</a></li>
        <li><a class="sf-nav-primary <?= $nav_active('subscribe') ?>" href="/SPEEDFAST/index.php?page=subscribe">Get Connected <span aria-hidden="true">↗</span></a></li>
        <li><a class="<?= $nav_active('signin') ?>" href="/SPEEDFAST/index.php?page=signin">Staff Login</a></li>
      <?php else: ?>
        <?php if ($is_admin): ?>
          <li><a class="<?= $nav_active('dashboard.php') ?>" href="/SPEEDFAST/modules/accounts/dashboard.php">Dashboard</a></li>
          <li><a class="<?= ($request_path === '/SPEEDFAST/modules/accounts/applications.php' || $request_path === '/SPEEDFAST/modules/accounts/application_view.php' || $request_path === '/SPEEDFAST/modules/notifications/index.php') ? 'is-active' : '' ?>" href="/SPEEDFAST/modules/accounts/applications.php">Applications</a></li>
          <li><a class="<?= $nav_active('modules/customer/') ?>" href="/SPEEDFAST/modules/customer/index.php">Customers</a></li>
          <li><a class="<?= $nav_active('modules/billing/') ?>" href="/SPEEDFAST/modules/billing/bills.php">Billing</a></li>
          <li><a class="<?= $nav_active('modules/reports/') ?>" href="/SPEEDFAST/modules/reports/index.php">Reports</a></li>
        <?php endif; ?>
        <li><a class="<?= $current_page === 'pay' ? 'is-active' : '' ?>" href="/SPEEDFAST/index.php?page=pay">Process Payment</a></li>
        <li><a class="<?= $nav_active('modules/payments/index.php') ?>" href="/SPEEDFAST/modules/payments/index.php">Payment History</a></li>
        <li><a class="<?= $nav_active('modules/payments/checkouts.php') ?>" href="/SPEEDFAST/modules/payments/checkouts.php">Online Checkouts</a></li>
        <li><a class="<?= $request_path === '/SPEEDFAST/change-password.php' ? 'is-active' : '' ?>" href="/SPEEDFAST/change-password.php">Change password</a></li>
        <li class="sf-nav-account"><span class="sf-nav-avatar"><?= htmlspecialchars(strtoupper(substr($_SESSION['username'] ?? 'S', 0, 1)), ENT_QUOTES, 'UTF-8') ?></span><span class="sf-nav-account-copy"><strong><?= htmlspecialchars($_SESSION['username'] ?? 'Staff', ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars($_SESSION['role'] ?? 'Staff', ENT_QUOTES, 'UTF-8') ?></small></span></li>
        <li><a class="sf-nav-logout" href="/SPEEDFAST/handlers/logout.php">Log out ↗</a></li>
      <?php endif; ?>
    </ul>
  </nav>
</header>
