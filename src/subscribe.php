<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/plans.php';
$brand = require __DIR__ . '/../app/config/brand.php';

$form_data = $_SESSION['form_data'] ?? [];
if (!is_array($form_data)) {
    $form_data = [];
}
unset($_SESSION['form_data']);
$form_value = static function (string $key) use ($form_data): string {
    $value = $form_data[$key] ?? '';
    return is_string($value) ? htmlspecialchars($value, ENT_QUOTES, 'UTF-8') : '';
};

$plans = load_service_plans();
$plan_ids = array_map(static fn(array $plan): int => (int) $plan['service_id'], $plans);

$selected_service = isset($form_data['service_id']) && is_scalar($form_data['service_id'])
    ? (int) $form_data['service_id']
    : 0;
$requested_service = filter_input(INPUT_GET, 'service', FILTER_VALIDATE_INT);
if ($selected_service === 0 && $requested_service) {
    $selected_service = (int) $requested_service;
}
if (!in_array($selected_service, $plan_ids, true)) {
    $selected_service = 0;
}

$page_title = 'Apply for fiber internet | RaySirPay';
$page_description = 'Apply for fiber internet service from SpeedFast Bindoy. Choose a monthly plan, send your details online, and let our team review your application.';
$needs_sweetalert = false;

include __DIR__ . '/header.php';
?>
<main id="main-content" class="sf-page sf-apply-page">
  <div class="sf-page-inner">
    <div class="sf-apply-grid">
      <aside class="sf-apply-intro sf-reveal">
        <span class="sf-eyebrow">Service application</span>
        <h1>Get connected with SpeedFast.</h1>
        <p>Tell us where you need service and which monthly plan fits your household. Our team will review your application and follow up with the next steps.</p>
        <ul class="sf-apply-perks">
          <li><b aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></b> A straightforward online application</li>
          <li><b aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></b> Clear monthly plan pricing</li>
          <li><b aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></b> Email updates after administrator review</li>
          <li><b aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></b> Online status tracking with your reference number</li>
        </ul>
        <div class="sf-apply-intro-note">
          <strong>Submitting this form does not activate your internet service.</strong>
          <p>An administrator must review your application first. If approved, our team will contact you to schedule installation. Service activation happens only after installation is complete.</p>
        </div>
        <p class="sf-apply-intro-foot">Already submitted an application? <a href="/SPEEDFAST/index.php?page=track">Track its status here</a>. For help, contact the SpeedFast team at <a href="mailto:<?= htmlspecialchars((string) $brand['support_email'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $brand['support_email'], ENT_QUOTES, 'UTF-8') ?></a> or <?= htmlspecialchars((string) $brand['support_phone'], ENT_QUOTES, 'UTF-8') ?>.</p>
      </aside>

      <section class="sf-panel sf-apply-card sf-reveal sf-reveal-scale" data-reveal-delay="1" aria-labelledby="application-heading">
        <div class="sf-panel-heading">
          <div>
            <span class="sf-eyebrow">Your details</span>
            <h2 id="application-heading" class="sf-panel-title">Application form</h2>
            <p class="sf-panel-subtitle">Fields marked with <span class="sf-required">*</span> are required. We use these details only to process your service application. You will receive a reference number and an email notification after the administrator's review.</p>
          </div>
        </div>

        <?php if (isset($_SESSION['error_msg'])): ?>
          <div class="sf-inline-alert error sf-apply-alert" role="alert"><span aria-hidden="true">!</span><div><?= nl2br(htmlspecialchars($_SESSION['error_msg'], ENT_QUOTES, 'UTF-8')); unset($_SESSION['error_msg']); ?></div></div>
        <?php endif; ?>

        <form id="applicationForm" action="/SPEEDFAST/handlers/subscribe_process.php" method="POST" class="sf-apply-form" data-loading-overlay="#applicationOverlay">
          <?= csrf_field() ?>

          <div class="sf-form-grid">
            <div class="sf-field">
              <label for="full_name">Full name <span class="sf-required" aria-hidden="true">*</span></label>
              <input type="text" id="full_name" name="full_name" placeholder="Juan Dela Cruz"
                     value="<?= $form_value('full_name') ?>"
                     pattern="[A-Za-zÀ-ÖØ-öø-ÿ' .-]{3,}" title="Letters, spaces, apostrophes, hyphens, and periods; minimum 3 characters"
                     autocomplete="name" maxlength="100" required>
            </div>

            <div class="sf-field">
              <label for="contact_no">Contact number <span class="sf-required" aria-hidden="true">*</span></label>
              <input type="tel" id="contact_no" name="contact_no" placeholder="09XXXXXXXXX"
                     value="<?= $form_value('contact_no') ?>"
                     pattern="09[0-9]{9}" title="11 digits starting with 09" inputmode="numeric"
                     autocomplete="tel-national" maxlength="11" required>
            </div>

            <div class="sf-field">
              <label for="email">Email address <span class="sf-required" aria-hidden="true">*</span></label>
              <input type="email" id="email" name="email" placeholder="name@email.com"
                     value="<?= $form_value('email') ?>"
                     autocomplete="email" maxlength="100" required>
            </div>

            <div class="sf-field">
              <label for="birthdate">Birthdate <span class="sf-required" aria-hidden="true">*</span></label>
              <input type="date" id="birthdate" name="birthdate" value="<?= $form_value('birthdate') ?>"
                     min="1900-01-01" max="<?= date('Y-m-d') ?>" autocomplete="bday" required>
            </div>

            <div class="sf-field is-full">
              <label for="address">Installation address <span class="sf-required" aria-hidden="true">*</span></label>
              <textarea id="address" name="address" class="sf-textarea" placeholder="Street, Barangay, City..." maxlength="255" autocomplete="street-address" required><?= $form_value('address') ?></textarea>
              <small class="sf-field-hint">Include the street, barangay, and municipality so the installation team can find your location.</small>
            </div>
          </div>

          <fieldset class="sf-plan-choice">
            <legend>Choose your monthly plan <span class="sf-required" aria-hidden="true">*</span></legend>
            <div class="sf-plan-options">
              <?php foreach ($plans as $plan): ?>
                <label class="sf-plan-option">
                  <input type="radio" name="service_id" value="<?= (int) $plan['service_id'] ?>" <?= $selected_service === (int) $plan['service_id'] ? 'checked' : '' ?> required>
                  <strong><?= htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8') ?></strong>
                  <span><?= htmlspecialchars($plan['description'], ENT_QUOTES, 'UTF-8') ?></span>
                  <em><?= plan_price((float) $plan['rate']) ?> <small>/ month</small></em>
                </label>
              <?php endforeach; ?>
            </div>
          </fieldset>

          <div class="sf-form-actions">
            <a href="/SPEEDFAST/index.php?page=home" class="sf-btn sf-btn-ghost">Cancel</a>
            <button type="submit" id="submitBtn" class="sf-btn sf-btn-primary sf-btn-lg">Submit application <span aria-hidden="true">→</span></button>
          </div>
        </form>
      </section>
    </div>
  </div>
</main>

<div id="applicationOverlay" class="sf-loading-overlay" aria-hidden="true">
  <div class="sf-loading-card" role="status" aria-live="polite">
    <span class="sf-loading-mark" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none"><path d="M13.2 2.5 5.8 13h5.1l-.5 8.5L18.5 10h-5.2l-.1-7.5Z" fill="currentColor" stroke="currentColor" stroke-linejoin="round"/></svg></span>
    <h2>Submitting application</h2>
    <p>Please wait while we prepare your account.</p>
    <div class="sf-loading-dots" aria-hidden="true"><span></span><span></span><span></span></div>
  </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
