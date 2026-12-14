<?php
// Public page router. index.php includes this file for every public route.
$page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : 'home';
$allowed_pages = ['home', 'signin', 'subscribe', 'about', 'pay', 'track'];
if (!in_array($page, $allowed_pages, true)) {
    $page = 'home';
}
if ($page === 'pay') {
    include __DIR__ . '/../modules/payments/pay.php';
    exit;
}
if ($page !== 'home') {
    include __DIR__ . "/$page.php";
    exit;
}

require_once __DIR__ . '/../config/plans.php';

$plans = load_service_plans();
$page_title = 'RaySirPay | Fiber internet by SpeedFast Bindoy';
$page_description = 'Dependable fiber internet for homes and businesses in Bindoy. Choose a monthly plan, apply online, and keep billing simple with SpeedFast.';
$needs_sweetalert = false;

include __DIR__ . '/header.php';
?>
<main id="main-content">
  <?php if (!empty($_SESSION['success_msg'])): ?>
  <div class="sf-home-alert sf-inline-alert success" role="status"><span aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span><?= htmlspecialchars($_SESSION['success_msg'], ENT_QUOTES, 'UTF-8') ?></div>
  <?php unset($_SESSION['success_msg']); endif; ?>

  <section class="sf-hero">
    <div class="sf-hero-wrap">
      <div class="sf-hero-copy">
        <div class="sf-hero-kicker sf-reveal"><span class="sf-pulse"></span> Fiber internet for everyday life</div>
        <h1 class="sf-reveal" data-reveal-delay="1">Good things happen at <span>full speed.</span></h1>
        <p class="sf-reveal" data-reveal-delay="2">Stay connected to work, learning, entertainment, and the people who matter with dependable fiber internet from SpeedFast Bindoy.</p>
        <div class="sf-hero-actions sf-reveal" data-reveal-delay="3">
          <a class="sf-btn sf-btn-primary" href="/SPEEDFAST/index.php?page=subscribe">Explore internet plans <span aria-hidden="true">→</span></a>
          <a class="sf-btn sf-btn-glass" href="/SPEEDFAST/index.php?page=about">Get to know us</a>
        </div>
        <div class="sf-hero-points sf-reveal" data-reveal-delay="4">
          <span><b aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></b> Easy application</span>
          <span><b aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></b> Simple monthly billing</span>
        </div>
      </div>
      <div class="sf-hero-visual sf-reveal sf-reveal-scale" data-reveal-delay="1">
        <div class="sf-hero-image-frame">
          <picture>
            <source type="image/webp" srcset="/SPEEDFAST/assets/images/new-700.webp 700w, /SPEEDFAST/assets/images/new-1400.webp 1400w" sizes="(max-width: 980px) calc(100vw - 44px), 560px">
            <img src="/SPEEDFAST/assets/images/new-1400.jpg" width="1400" height="788" alt="Fast fiber internet connectivity" fetchpriority="high" decoding="async">
          </picture>
        </div>
        <div class="sf-float-card"><span class="sf-float-icon" aria-hidden="true"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14 0"/><path d="M8.5 16.03a6 6 0 0 1 7 0"/><path d="M2 8.82a15 15 0 0 1 20 0"/><circle cx="12" cy="20" r="1"/></svg></span><span><strong>Stay in your flow</strong><small>For home, work, and everything between</small></span></div>
      </div>
    </div>
  </section>

  <div class="sf-trust-strip">
    <span class="sf-reveal"><b aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1Z"/><path d="m9 12 2 2 4-4"/></svg></b> Reliable connectivity</span>
    <span class="sf-reveal"><b aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 2 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5"/><path d="m3 17 9 5 9-5"/></svg></b> Plans for every household</span>
    <span class="sf-reveal"><b aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/></svg></b> Straightforward monthly rates</span>
    <span class="sf-reveal"><b aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="m9 15 2 2 4-4"/></svg></b> Easy service application</span>
  </div>

  <section class="sf-section">
    <div class="sf-section-inner">
      <div class="sf-section-title sf-reveal"><span class="sf-eyebrow">Designed around you</span><h2>Everything you need to stay connected.</h2><p>Get a straightforward internet experience, from choosing a plan to keeping track of your monthly service.</p></div>
      <div class="sf-feature-grid">
        <article class="sf-feature sf-reveal">
          <div class="sf-feature-icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14 0"/><path d="M8.5 16.03a6 6 0 0 1 7 0"/><path d="M2 8.82a15 15 0 0 1 20 0"/><circle cx="12" cy="20" r="1"/></svg></div>
          <h3>Connection for your day</h3><p>Support your everyday browsing, online classes, remote work, video calls, and entertainment.</p>
        </article>
        <article class="sf-feature sf-reveal">
          <div class="sf-feature-icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/></svg></div>
          <h3>Clear monthly billing</h3><p>Keep service charges and payment records organized with a simpler billing experience.</p>
        </article>
        <article class="sf-feature sf-reveal">
          <div class="sf-feature-icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="m9 15 2 2 4-4"/></svg></div>
          <h3>Easy application</h3><p>Submit your details and preferred service plan through a convenient online application.</p>
        </article>
      </div>
    </div>
  </section>

  <section class="sf-section sf-plan-section">
    <div class="sf-section-inner sf-plan-section-inner">
      <div class="sf-section-title sf-reveal"><span class="sf-eyebrow">Find your fit</span><h2>A plan for your kind of day.</h2><p>Choose a monthly service plan that fits your household. Final availability and activation are subject to application review.</p></div>
      <div class="sf-plan-grid">
        <?php $plan_count = count($plans); ?>
        <?php foreach ($plans as $index => $plan): ?>
          <?php $featured = $plan_count > 1 && $index === intdiv($plan_count - 1, 2); ?>
          <article class="sf-plan sf-reveal<?= $featured ? ' sf-plan-featured' : '' ?>">
            <?php if ($featured): ?><span class="sf-popular">Popular choice</span><?php endif; ?>
            <h3><?= htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8') ?></h3>
            <p><?= htmlspecialchars($plan['description'], ENT_QUOTES, 'UTF-8') ?></p>
            <div class="sf-plan-price"><?= plan_price((float) $plan['rate']) ?> <small>/ month</small></div>
            <div class="sf-plan-speed">Fiber internet service</div>
            <a class="sf-btn <?= $featured ? 'sf-btn-primary' : 'sf-btn-secondary' ?>" href="/SPEEDFAST/index.php?page=subscribe&amp;service=<?= (int) $plan['service_id'] ?>"><?= $featured ? 'Choose this plan' : 'Apply for this plan' ?> <span aria-hidden="true">→</span></a>
          </article>
        <?php endforeach; ?>
      </div>
      <p class="sf-plan-note">Plans and monthly rates are loaded from the current service catalog. Availability is confirmed during application review.</p>
    </div>
  </section>

  <section class="sf-section"><div class="sf-section-inner"><div class="sf-cta-band sf-reveal sf-reveal-scale"><div><h2>Ready to get connected?</h2><p>Send your service application online and let the SpeedFast team review your request.</p></div><a class="sf-btn sf-btn-light" href="/SPEEDFAST/index.php?page=subscribe">Start your application <span aria-hidden="true">→</span></a></div></div></section>
</main>
<?php include __DIR__ . '/footer.php'; ?>
