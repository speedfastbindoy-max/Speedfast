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
$nav_current = static function (string $needle) use ($nav_active): string {
    return trim($nav_active($needle)) !== '' ? ' aria-current="page"' : '';
};

$staff_dashboard_active = $request_path === '/SPEEDFAST/modules/accounts/dashboard.php';
$staff_apps_active = in_array($request_path, [
    '/SPEEDFAST/modules/accounts/applications.php',
    '/SPEEDFAST/modules/accounts/application_view.php',
], true);
$staff_customers_active = strpos($request_path, '/modules/customer/') !== false;
$staff_billing_active = strpos($request_path, '/modules/billing/') !== false;
$staff_reports_active = strpos($request_path, '/modules/reports/') !== false;
$staff_history_active = $request_path === '/SPEEDFAST/modules/payments/index.php';
$staff_checkouts_active = $request_path === '/SPEEDFAST/modules/payments/checkouts.php';
$staff_cashier_active = $current_page === 'pay' || $request_path === '/SPEEDFAST/modules/payments/pay.php';
$staff_password_active = $request_path === '/SPEEDFAST/change-password.php';
$staff_home_url = $is_admin
    ? $base_url . 'modules/accounts/dashboard.php'
    : $base_url . 'index.php?page=pay';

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
$appbar_title = trim(explode('|', (string) $page_title)[0]);
$user_initial = strtoupper(substr((string) ($_SESSION['username'] ?? 'S'), 0, 1));
$user_name = (string) ($_SESSION['username'] ?? 'Staff');
$user_role = (string) ($_SESSION['role'] ?? 'Staff');
?>
<!DOCTYPE html>
<html lang="en" class="sf-html">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#050b16">
  <meta name="color-scheme" content="dark">
  <script>document.documentElement.classList.add('js');setTimeout(function(){if(!window.__sfMotionLoaded){document.querySelectorAll('.sf-reveal').forEach(function(e){e.classList.add('is-visible')});}},3000);</script>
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
  <link rel="preconnect" href="https://cdn.jsdelivr.net">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="<?= $asset_url('assets/css/output.css') ?>">
  <link rel="stylesheet" href="<?= $asset_url('assets/css/modern-ui.css') ?>">
  <link rel="stylesheet" href="<?= $asset_url('assets/css/ui-polish.css') ?>">
  <link rel="stylesheet" href="<?= $asset_url('assets/css/premium-ui.css') ?>">
  <?php if ($current_page === 'home' && !$is_logged_in): ?>
  <link rel="preload" as="image" href="/SPEEDFAST/assets/images/new-1400.jpg" imagesrcset="/SPEEDFAST/assets/images/new-700.webp 700w, /SPEEDFAST/assets/images/new-1400.webp 1400w" imagesizes="(max-width: 980px) calc(100vw - 44px), 560px">
  <?php endif; ?>
  <?php if ($needs_sweetalert): ?>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js"></script>
  <?php endif; ?>
  <script src="<?= $asset_url('assets/vendor/gsap/gsap.min.js') ?>" defer></script>
  <script src="<?= $asset_url('assets/vendor/gsap/ScrollTrigger.min.js') ?>" defer></script>
  <script src="<?= $asset_url('assets/js/motion.js') ?>" defer></script>
  <script src="<?= $asset_url('assets/js/app.js') ?>" defer></script>
</head>
<body class="<?= $is_logged_in ? 'sf-staff-body' : 'sf-public-body' ?>" data-page="<?= htmlspecialchars($current_page, ENT_QUOTES, 'UTF-8') ?>">
<a class="sf-skip-link" href="#main-content">Skip to main content</a>
<div class="sf-scroll-progress" aria-hidden="true" data-scroll-progress><span></span></div>

<?php if ($is_logged_in): ?>
<div class="sf-sidebar-backdrop" data-sidebar-close hidden></div>
<aside class="sf-sidebar" id="sfStaffNav" aria-label="Staff navigation" data-sidebar>
  <div class="sf-sidebar-head">
    <a href="<?= $staff_home_url ?>" class="sf-brand sf-sidebar-brand" aria-label="RaySirPay staff workspace">
      <span class="sf-brand-mark" aria-hidden="true"><svg width="23" height="23" viewBox="0 0 24 24" fill="none"><path d="M13.2 2.5 5.8 13h5.1l-.5 8.5L18.5 10h-5.2l-.1-7.5Z" fill="currentColor" stroke="currentColor" stroke-linejoin="round"/></svg></span>
      <span class="sf-brand-copy"><span class="sf-brand-name">RaySirPay</span><span class="sf-brand-sub">SpeedFast workspace</span></span>
    </a>
    <button class="sf-sidebar-close" type="button" aria-label="Close navigation" data-sidebar-close>
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
    </button>
  </div>

  <nav class="sf-sidebar-nav" aria-label="Staff sections">
    <span class="sf-sidebar-label"><?= $is_admin ? 'Operations' : 'Cashier desk' ?></span>
    <?php if ($is_admin): ?>
      <a class="sf-sidebar-link<?= $staff_dashboard_active ? ' is-active' : '' ?>" href="<?= $base_url ?>modules/accounts/dashboard.php"<?= $staff_dashboard_active ? ' aria-current="page"' : '' ?>>
        <span class="sf-sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg></span>
        <span>Overview</span>
      </a>
      <a class="sf-sidebar-link<?= $staff_apps_active ? ' is-active' : '' ?>" href="<?= $base_url ?>modules/accounts/applications.php"<?= $staff_apps_active ? ' aria-current="page"' : '' ?>>
        <span class="sf-sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/></svg></span>
        <span>Applications</span>
      </a>
      <a class="sf-sidebar-link<?= $staff_customers_active ? ' is-active' : '' ?>" href="<?= $base_url ?>modules/customer/index.php"<?= $staff_customers_active ? ' aria-current="page"' : '' ?>>
        <span class="sf-sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>
        <span>Customers</span>
      </a>
      <a class="sf-sidebar-link<?= $staff_billing_active ? ' is-active' : '' ?>" href="<?= $base_url ?>modules/billing/bills.php"<?= $staff_billing_active ? ' aria-current="page"' : '' ?>>
        <span class="sf-sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/></svg></span>
        <span>Billing</span>
      </a>
      <a class="sf-sidebar-link<?= $staff_reports_active ? ' is-active' : '' ?>" href="<?= $base_url ?>modules/reports/index.php"<?= $staff_reports_active ? ' aria-current="page"' : '' ?>>
        <span class="sf-sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 6-7"/></svg></span>
        <span>Reports</span>
      </a>
    <?php endif; ?>
    <a class="sf-sidebar-link<?= $staff_cashier_active ? ' is-active' : '' ?>" href="<?= $base_url ?>index.php?page=pay"<?= $staff_cashier_active ? ' aria-current="page"' : '' ?>>
      <span class="sf-sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></span>
      <span>Process payment</span>
    </a>
    <a class="sf-sidebar-link<?= $staff_history_active ? ' is-active' : '' ?>" href="<?= $base_url ?>modules/payments/index.php"<?= $staff_history_active ? ' aria-current="page"' : '' ?>>
      <span class="sf-sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><rect x="6" y="11" width="3" height="6" rx="1"/><rect x="11" y="7" width="3" height="10" rx="1"/><rect x="16" y="9" width="3" height="8" rx="1"/></svg></span>
      <span>Payment history</span>
    </a>
    <a class="sf-sidebar-link<?= $staff_checkouts_active ? ' is-active' : '' ?>" href="<?= $base_url ?>modules/payments/checkouts.php"<?= $staff_checkouts_active ? ' aria-current="page"' : '' ?>>
      <span class="sf-sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M16 12h4"/><path d="M6 9h4"/></svg></span>
      <span>Online checkouts</span>
    </a>

    <span class="sf-sidebar-label">Workspace</span>
    <?php if ($is_admin): ?>
      <a class="sf-sidebar-link<?= $request_path === '/SPEEDFAST/modules/notifications/index.php' ? ' is-active' : '' ?>" href="<?= $base_url ?>modules/notifications/index.php"<?= $request_path === '/SPEEDFAST/modules/notifications/index.php' ? ' aria-current="page"' : '' ?>>
        <span class="sf-sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg></span>
        <span>Notifications</span>
      </a>
    <?php endif; ?>
    <a class="sf-sidebar-link<?= $staff_password_active ? ' is-active' : '' ?>" href="<?= $base_url ?>change-password.php"<?= $staff_password_active ? ' aria-current="page"' : '' ?>>
      <span class="sf-sidebar-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>
      <span>Change password</span>
    </a>
  </nav>

  <div class="sf-sidebar-foot">
    <a class="sf-sidebar-return" href="<?= $base_url ?>index.php?page=home">
      <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13a6 6 0 0 0-6-6H3"/><path d="m8 3-5 4 5 4"/></svg>
      View public website
    </a>
    <div class="sf-sidebar-user">
      <span class="sf-nav-avatar" aria-hidden="true"><?= htmlspecialchars($user_initial, ENT_QUOTES, 'UTF-8') ?></span>
      <span class="sf-sidebar-user-copy"><strong><?= htmlspecialchars($user_name, ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars($user_role, ENT_QUOTES, 'UTF-8') ?></small></span>
      <a class="sf-sidebar-logout" href="<?= $base_url ?>handlers/logout.php" aria-label="Log out">↗</a>
    </div>
  </div>
</aside>

<header class="sf-appbar">
  <div class="sf-appbar-leading">
    <button class="sf-menu-toggle sf-appbar-toggle" type="button" aria-label="Open staff navigation" aria-expanded="false" aria-controls="sfStaffNav" data-sidebar-toggle>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
    </button>
    <div class="sf-appbar-title">
      <span><?= $is_admin ? 'Operations workspace' : 'Cashier workspace' ?></span>
      <strong><?= htmlspecialchars($appbar_title, ENT_QUOTES, 'UTF-8') ?></strong>
    </div>
  </div>
  <div class="sf-appbar-actions">
    <span class="sf-system-status"><span aria-hidden="true"></span> Signed in</span>
    <a class="sf-appbar-quick" href="<?= $base_url ?>index.php?page=pay">Process payment <span aria-hidden="true">→</span></a>
    <div class="sf-account-dropdown">
      <button class="sf-account-trigger" type="button" aria-expanded="false" aria-haspopup="true" aria-controls="sfAccountMenu" data-menu-trigger="sfAccountMenu">
        <span class="sf-nav-avatar" aria-hidden="true"><?= htmlspecialchars($user_initial, ENT_QUOTES, 'UTF-8') ?></span>
        <span class="sf-account-trigger-copy"><strong><?= htmlspecialchars($user_name, ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars($user_role, ENT_QUOTES, 'UTF-8') ?></small></span>
        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
      </button>
      <div class="sf-account-menu" id="sfAccountMenu" role="menu" hidden>
        <div class="sf-account-menu-head"><strong><?= htmlspecialchars($user_name, ENT_QUOTES, 'UTF-8') ?></strong><span><?= htmlspecialchars($user_role, ENT_QUOTES, 'UTF-8') ?> · RaySirPay</span></div>
        <a role="menuitem" href="<?= $base_url ?>change-password.php">Change password</a>
        <a role="menuitem" href="<?= $base_url ?>index.php?page=home">View public website</a>
        <a role="menuitem" href="<?= $base_url ?>handlers/logout.php" class="is-danger">Log out</a>
      </div>
    </div>
  </div>
</header>
<?php else: ?>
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
      <li><a class="<?= trim($nav_active('home')) ?>" href="/SPEEDFAST/index.php?page=home"<?= $nav_current('home') ?>>Home</a></li>
      <li><a class="<?= trim($nav_active('about')) ?>" href="/SPEEDFAST/index.php?page=about"<?= $nav_current('about') ?>>About</a></li>
      <li><a class="<?= trim($nav_active('track')) ?>" href="/SPEEDFAST/index.php?page=track"<?= $nav_current('track') ?>>Track application</a></li>
      <li><a class="sf-nav-primary <?= trim($nav_active('subscribe')) ?>" href="/SPEEDFAST/index.php?page=subscribe"<?= $nav_current('subscribe') ?>>Get Connected <span aria-hidden="true">↗</span></a></li>
      <li><a class="<?= trim($nav_active('signin')) ?>" href="/SPEEDFAST/index.php?page=signin"<?= $nav_current('signin') ?>>Staff Login</a></li>
    </ul>
  </nav>
</header>
<?php endif; ?>
