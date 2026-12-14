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

$brand = require __DIR__ . '/../app/config/brand.php';
$plans = load_service_plans();
$page_title = 'RaySirPay | Fiber internet by SpeedFast Bindoy';
$page_description = 'Dependable fiber internet for homes and businesses in Bindoy. Choose a monthly plan, apply online, and keep billing simple with SpeedFast.';
$needs_sweetalert = false;

$journey_steps = [
    ['number' => '01', 'title' => 'Submit your application', 'copy' => 'Choose a monthly plan and send your details through the secure online application form.'],
    ['number' => '02', 'title' => 'Application review', 'copy' => 'The SpeedFast team reviews your request and contacts you about the next steps.'],
    ['number' => '03', 'title' => 'Installation schedule', 'copy' => 'If your application is approved, the team coordinates installation for your location.'],
    ['number' => '04', 'title' => 'Service activation', 'copy' => 'Your subscription becomes active only after the installation is complete.'],
];

include __DIR__ . '/header.php';
?>
<main id="main-content">
  <?php if (!empty($_SESSION['success_msg'])): ?>
  <div class="sf-home-alert sf-inline-alert success" role="status"><span aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span><?= htmlspecialchars($_SESSION['success_msg'], ENT_QUOTES, 'UTF-8') ?></div>
  <?php unset($_SESSION['success_msg']); endif; ?>

  <section class="sf-hero sf-premium-hero" data-motion-hero>
    <div class="sf-hero-ambient" aria-hidden="true">
      <span class="sf-hero-glow sf-hero-glow-a" data-hero-glow></span>
      <span class="sf-hero-glow sf-hero-glow-b" data-hero-glow></span>
      <span class="sf-hero-mesh" data-hero-mesh></span>
      <span class="sf-hero-rail"></span>
    </div>
    <div class="sf-hero-wrap">
      <div class="sf-hero-copy">
        <div class="sf-hero-kicker" data-hero-kicker><span class="sf-pulse"></span> Fiber internet for everyday life</div>
        <h1 class="sf-hero-title" data-hero-title>
          <span class="sf-line"><span class="sf-line-inner">Good things happen</span></span>
          <span class="sf-line"><span class="sf-line-inner">at <span class="sf-text-gradient">full speed.</span></span></span>
        </h1>
        <p data-hero-copy>Stay connected to work, learning, entertainment, and the people who matter with dependable fiber internet from SpeedFast Bindoy.</p>
        <div class="sf-hero-actions" data-hero-actions>
          <a class="sf-btn sf-btn-primary sf-btn-lg" href="/SPEEDFAST/index.php?page=subscribe">Explore internet plans <span aria-hidden="true">→</span></a>
          <a class="sf-btn sf-btn-glass sf-btn-lg" href="/SPEEDFAST/index.php?page=about">Get to know us</a>
        </div>
        <div class="sf-hero-points" data-hero-points>
          <span><b aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></b> Easy application</span>
          <span><b aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></b> Simple monthly billing</span>
          <span><b aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></b> Status tracking</span>
        </div>
      </div>
      <div class="sf-hero-visual" data-hero-visual>
        <div class="sf-hero-orbit" aria-hidden="true"><span></span><span></span><span></span></div>
        <div class="sf-hero-image-frame" data-hero-frame>
          <div class="sf-hero-image-topbar" aria-hidden="true">
            <span class="sf-hero-window-dots"><i></i><i></i><i></i></span>
            <span class="sf-hero-window-label">speedfast / fiber</span>
            <span class="sf-hero-window-live"><span></span> Connected</span>
          </div>
          <picture>
            <source type="image/webp" srcset="/SPEEDFAST/assets/images/new-700.webp 700w, /SPEEDFAST/assets/images/new-1400.webp 1400w" sizes="(max-width: 980px) calc(100vw - 44px), 560px">
            <img src="/SPEEDFAST/assets/images/new-1400.jpg" width="1400" height="788" alt="Fast fiber internet connectivity" fetchpriority="high" decoding="async">
          </picture>
          <div class="sf-hero-image-caption">
            <span class="sf-hero-caption-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14 0"/><path d="M8.5 16.03a6 6 0 0 1 7 0"/><path d="M2 8.82a15 15 0 0 1 20 0"/><circle cx="12" cy="20" r="1"/></svg></span>
            <span><strong>Fiber internet</strong><small>For home, work, and everything between</small></span>
          </div>
        </div>
        <div class="sf-float-card sf-float-card-top" data-hero-float>
          <span class="sf-float-icon" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/></svg></span>
          <span><strong>Clear monthly billing</strong><small>Payment records kept in order</small></span>
          <span class="sf-float-check" aria-hidden="true">✓</span>
        </div>
        <div class="sf-float-card sf-float-card-bottom" data-hero-float>
          <span class="sf-float-icon sf-float-icon-cyan" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="m9 15 2 2 4-4"/></svg></span>
          <span><strong>Application updates</strong><small>Review status in one place</small></span>
        </div>
      </div>
    </div>
    <div class="sf-hero-edge" aria-hidden="true"></div>
  </section>

  <div class="sf-trust-strip" aria-label="SpeedFast service highlights">
    <span class="sf-reveal"><b aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1Z"/><path d="m9 12 2 2 4-4"/></svg></b> Reliable connectivity</span>
    <span class="sf-reveal"><b aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 2 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5"/><path d="m3 17 9 5 9-5"/></svg></b> Plans for every household</span>
    <span class="sf-reveal"><b aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/></svg></b> Straightforward monthly rates</span>
    <span class="sf-reveal"><b aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="m9 15 2 2 4-4"/></svg></b> Easy service application</span>
  </div>

  <section class="sf-section sf-capability-section">
    <div class="sf-section-inner">
      <div class="sf-section-title sf-reveal"><span class="sf-eyebrow">Designed around you</span><h2>Everything you need to stay connected.</h2><p>Get a straightforward internet experience, from choosing a plan to keeping track of your monthly service.</p></div>
      <div class="sf-feature-grid">
        <article class="sf-feature sf-reveal">
          <span class="sf-feature-index" aria-hidden="true">01</span>
          <div class="sf-feature-icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14 0"/><path d="M8.5 16.03a6 6 0 0 1 7 0"/><path d="M2 8.82a15 15 0 0 1 20 0"/><circle cx="12" cy="20" r="1"/></svg></div>
          <h3>Connection for your day</h3><p>Support your everyday browsing, online classes, remote work, video calls, and entertainment.</p>
          <span class="sf-feature-line" aria-hidden="true"></span>
        </article>
        <article class="sf-feature sf-reveal">
          <span class="sf-feature-index" aria-hidden="true">02</span>
          <div class="sf-feature-icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/></svg></div>
          <h3>Clear monthly billing</h3><p>Keep service charges and payment records organized with a simpler billing experience.</p>
          <span class="sf-feature-line" aria-hidden="true"></span>
        </article>
        <article class="sf-feature sf-reveal">
          <span class="sf-feature-index" aria-hidden="true">03</span>
          <div class="sf-feature-icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="m9 15 2 2 4-4"/></svg></div>
          <h3>Easy application</h3><p>Submit your details and preferred service plan through a convenient online application.</p>
          <span class="sf-feature-line" aria-hidden="true"></span>
        </article>
      </div>
    </div>
  </section>

  <section class="sf-section sf-journey-section">
    <div class="sf-section-inner">
      <div class="sf-journey-layout">
        <div class="sf-journey-intro sf-reveal">
          <span class="sf-eyebrow">A clear path</span>
          <h2>From application to activation.</h2>
          <p>Know what happens next. Every service request follows a reviewed path before a connection becomes active.</p>
          <a class="sf-text-cta" href="/SPEEDFAST/index.php?page=track">Already applied? Track your application <span aria-hidden="true">→</span></a>
        </div>
        <ol class="sf-journey-list" data-motion-journey>
          <?php foreach ($journey_steps as $index => $step): ?>
            <li class="sf-journey-step sf-reveal">
              <span class="sf-journey-number" aria-hidden="true"><?= htmlspecialchars($step['number'], ENT_QUOTES, 'UTF-8') ?></span>
              <div><h3><?= htmlspecialchars($step['title'], ENT_QUOTES, 'UTF-8') ?></h3><p><?= htmlspecialchars($step['copy'], ENT_QUOTES, 'UTF-8') ?></p></div>
            </li>
          <?php endforeach; ?>
        </ol>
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
            <span class="sf-plan-kicker">Monthly fiber plan</span>
            <h3><?= htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8') ?></h3>
            <p><?= htmlspecialchars($plan['description'], ENT_QUOTES, 'UTF-8') ?></p>
            <div class="sf-plan-price"><span data-counter="<?= (float) $plan['rate'] ?>" data-counter-prefix="₱" data-counter-decimals="<?= ((float) $plan['rate'] === floor((float) $plan['rate'])) ? '0' : '2' ?>"><?= plan_price((float) $plan['rate']) ?></span> <small>/ month</small></div>
            <div class="sf-plan-speed">Fiber internet service</div>
            <ul class="sf-plan-includes">
              <li><span aria-hidden="true">✓</span> Monthly service billing</li>
              <li><span aria-hidden="true">✓</span> Application review before activation</li>
              <li><span aria-hidden="true">✓</span> Status tracking with your reference</li>
            </ul>
            <a class="sf-btn <?= $featured ? 'sf-btn-primary' : 'sf-btn-secondary' ?>" href="/SPEEDFAST/index.php?page=subscribe&amp;service=<?= (int) $plan['service_id'] ?>"><?= $featured ? 'Choose this plan' : 'Apply for this plan' ?> <span aria-hidden="true">→</span></a>
          </article>
        <?php endforeach; ?>
      </div>
      <p class="sf-plan-note">Plans and monthly rates are loaded from the current service catalog. Availability is confirmed during application review.</p>
    </div>
  </section>

  <section class="sf-section sf-closing-section">
    <div class="sf-section-inner">
      <div class="sf-cta-band sf-reveal sf-reveal-scale">
        <div class="sf-cta-glow" aria-hidden="true"></div>
        <div class="sf-cta-copy"><span class="sf-eyebrow">Ready when you are</span><h2>Ready to get connected?</h2><p>Send your service application online and let the SpeedFast team review your request.</p></div>
        <div class="sf-cta-actions">
          <a class="sf-btn sf-btn-light sf-btn-lg" href="/SPEEDFAST/index.php?page=subscribe">Start your application <span aria-hidden="true">→</span></a>
          <a class="sf-cta-contact" href="mailto:<?= htmlspecialchars((string) $brand['support_email'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $brand['support_email'], ENT_QUOTES, 'UTF-8') ?></a>
        </div>
      </div>
    </div>
  </section>
</main>
<?php include __DIR__ . '/footer.php'; ?>
