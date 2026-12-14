<?php
// src/track.php - Read-only customer application tracking. Access is verified
// with an application reference plus the registered email address.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../app/services/bootstrap.php';

$brand = require __DIR__ . '/../app/config/brand.php';
$portalTtl = 1800;
$portal = $_SESSION['customer_portal'] ?? null;
$portalActive = is_array($portal)
    && !empty($portal['customer_id'])
    && isset($portal['last_seen'])
    && (time() - (int) $portal['last_seen']) < $portalTtl;

if (!$portalActive && is_array($portal)) {
    unset($_SESSION['customer_portal']);
    $_SESSION['track_notice'] = 'Your tracking session expired after 30 minutes of inactivity. Please verify your application again.';
}

$trackError = $_SESSION['track_error'] ?? '';
unset($_SESSION['track_error']);
$trackNotice = $_SESSION['track_notice'] ?? '';
unset($_SESSION['track_notice']);
$trackSuccess = $_SESSION['track_success'] ?? '';
unset($_SESSION['track_success']);

$customer = null;
$applications = [];
$notificationsByAccount = [];
$selectedReference = '';
$prefillReference = strtoupper(query_string('reference'));

if ($portalActive) {
    $customerStmt = $conn->prepare('SELECT * FROM customers WHERE customer_id = ? LIMIT 1');
    $customerStmt->bind_param('i', $portal['customer_id']);
    $customerStmt->execute();
    $customer = $customerStmt->get_result()->fetch_assoc();
    $customerStmt->close();

    if (!$customer) {
        unset($_SESSION['customer_portal']);
        $portalActive = false;
        $trackError = 'We could not find the customer record for this tracking session. Please verify again.';
    } else {
        $_SESSION['customer_portal']['last_seen'] = time();
        $selectedReference = (string) ($portal['reference'] ?? '');

        $accountStmt = $conn->prepare(
            'SELECT a.*, s.service_name, s.monthly_rate, s.description,
                    u.username AS reviewer_username
             FROM accounts a
             JOIN services s ON a.service_id = s.service_id
             LEFT JOIN users u ON u.user_id = a.reviewed_by
             WHERE a.customer_id = ?
             ORDER BY (a.account_number = ?) DESC,
                      COALESCE(a.submitted_at, a.start_date, a.reviewed_at) DESC,
                      a.account_id DESC'
        );
        $accountStmt->bind_param('is', $portal['customer_id'], $selectedReference);
        $accountStmt->execute();
        $accountResult = $accountStmt->get_result();
        while ($row = $accountResult->fetch_assoc()) {
            $applications[] = $row;
        }
        $accountStmt->close();

        $notificationStmt = $conn->prepare(
            'SELECT n.*
             FROM application_notifications n
             JOIN accounts a ON a.account_id = n.account_id
             WHERE a.customer_id = ?
             ORDER BY n.notification_id DESC'
        );
        $notificationStmt->bind_param('i', $portal['customer_id']);
        $notificationStmt->execute();
        $notificationResult = $notificationStmt->get_result();
        while ($row = $notificationResult->fetch_assoc()) {
            $notificationsByAccount[(int) $row['account_id']][] = $row;
        }
        $notificationStmt->close();
    }
}

$page_title = $portalActive ? 'Track your application | RaySirPay' : 'Track your application | RaySirPay';
$page_description = 'Check the review status of your SpeedFast Bindoy internet service application using your application reference and registered email address.';
$page_robots = 'noindex,nofollow';
$needs_sweetalert = false;

include __DIR__ . '/header.php';
?>
<main id="main-content" class="sf-page sf-track-page">
  <div class="sf-page-inner">
    <?php if (!$portalActive): ?>
      <div class="sf-track-login-grid">
        <section class="sf-track-intro sf-reveal">
          <span class="sf-eyebrow">Application tracking</span>
          <h1>Check your application status.</h1>
          <p>Enter the reference number from your application and the email address you registered with. This gives you a secure, read-only view of your subscription request.</p>
          <div class="sf-track-steps" aria-label="What you can view">
            <div><span aria-hidden="true">01</span><strong>Application progress</strong><p>See whether your application is pending, under review, approved, or rejected.</p></div>
            <div><span aria-hidden="true">02</span><strong>Decision details</strong><p>View the decision date, administrator remarks, and any rejection reason.</p></div>
            <div><span aria-hidden="true">03</span><strong>Notification status</strong><p>See whether the approval or rejection email and local SMS record were created.</p></div>
          </div>
          <div class="sf-track-support">
            <strong>Need help finding your reference?</strong>
            <p>Contact the SpeedFast office at <a href="mailto:<?= htmlspecialchars((string) $brand['support_email'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $brand['support_email'], ENT_QUOTES, 'UTF-8') ?></a> or <?= htmlspecialchars((string) $brand['support_phone'], ENT_QUOTES, 'UTF-8') ?>.</p>
          </div>
        </section>

        <section class="sf-panel sf-track-login-card sf-reveal sf-reveal-scale" aria-labelledby="track-heading">
          <div class="sf-panel-heading">
            <div>
              <span class="sf-eyebrow">Secure access</span>
              <h2 id="track-heading" class="sf-panel-title">Application reference</h2>
              <p class="sf-panel-subtitle">Both details must match the application on record.</p>
            </div>
          </div>

          <?php if ($trackError !== ''): ?>
            <div class="sf-inline-alert error" role="alert"><span aria-hidden="true">!</span><div><?= htmlspecialchars($trackError, ENT_QUOTES, 'UTF-8') ?></div></div>
          <?php endif; ?>
          <?php if ($trackNotice !== ''): ?>
            <div class="sf-inline-alert warning" role="status"><span aria-hidden="true">!</span><div><?= htmlspecialchars($trackNotice, ENT_QUOTES, 'UTF-8') ?></div></div>
          <?php endif; ?>

          <form method="POST" action="/SPEEDFAST/handlers/track_access.php" class="sf-track-form">
            <?= csrf_field() ?>
            <div class="sf-field">
              <label for="reference">Application reference</label>
              <input type="text" id="reference" name="reference" value="<?= htmlspecialchars($prefillReference, ENT_QUOTES, 'UTF-8') ?>" placeholder="ACC-2026-00000" maxlength="50" autocomplete="off" required>
              <small class="sf-field-hint">Example: ACC-2026-37015. It was shown after you submitted your application.</small>
            </div>
            <div class="sf-field">
              <label for="track_email">Registered email address</label>
              <input type="email" id="track_email" name="email" placeholder="name@email.com" maxlength="100" autocomplete="email" required>
            </div>
            <button type="submit" class="sf-btn sf-btn-primary sf-btn-block sf-btn-lg">View application status</button>
          </form>
          <p class="sf-track-privacy">For your privacy, this page only shows applications that belong to the verified email address. It does not allow changes to an application or to your service.</p>
          <p class="sf-track-switch">Already submitted a new application? <a href="/SPEEDFAST/index.php?page=subscribe">Apply for service →</a></p>
        </section>
      </div>
    <?php else: ?>
      <section class="sf-page-heading sf-track-heading">
        <div>
          <span class="sf-eyebrow">Customer portal</span>
          <h1>Hello, <?= htmlspecialchars((string) $customer['full_name'], ENT_QUOTES, 'UTF-8') ?>.</h1>
          <p>This is a read-only view of your SpeedFast application record. Verification expires after 30 minutes of inactivity.</p>
        </div>
        <div class="sf-heading-actions">
          <span class="sf-track-verified"><span aria-hidden="true">✓</span> <?= htmlspecialchars(ApplicationStatus::maskEmail((string) $customer['email']), ENT_QUOTES, 'UTF-8') ?></span>
          <form method="POST" action="/SPEEDFAST/handlers/track_logout.php">
            <?= csrf_field() ?>
            <button type="submit" class="sf-btn sf-btn-ghost">Sign out</button>
          </form>
        </div>
      </section>

      <?php if ($trackSuccess !== ''): ?>
        <div class="sf-inline-alert success" role="status"><span aria-hidden="true">✓</span><div><?= htmlspecialchars($trackSuccess, ENT_QUOTES, 'UTF-8') ?></div></div>
      <?php endif; ?>
      <?php if ($trackNotice !== ''): ?>
        <div class="sf-inline-alert warning" role="status"><span aria-hidden="true">!</span><div><?= htmlspecialchars($trackNotice, ENT_QUOTES, 'UTF-8') ?></div></div>
      <?php endif; ?>
      <?php if ($trackError !== ''): ?>
        <div class="sf-inline-alert error" role="alert"><span aria-hidden="true">!</span><div><?= htmlspecialchars($trackError, ENT_QUOTES, 'UTF-8') ?></div></div>
      <?php endif; ?>

      <?php if (!$applications): ?>
        <section class="sf-panel">
          <div class="sf-empty-state">
            <span aria-hidden="true">⌁</span>
            <strong>No application records found</strong>
            <p>This customer record does not have a subscription application yet. Please contact the SpeedFast office if you believe this is a mistake.</p>
            <a href="/SPEEDFAST/index.php?page=subscribe" class="sf-btn sf-btn-primary">Start an application</a>
          </div>
        </section>
      <?php else: ?>
        <div class="sf-portal-list">
          <?php foreach ($applications as $account): ?>
            <?php
              $appState = ApplicationStatus::application((string) $account['application_status']);
              $serviceState = ApplicationStatus::service((string) $account['status']);
              $submitted = $account['submitted_at'] ?: $account['start_date'];
              $accountNotifications = $notificationsByAccount[(int) $account['account_id']] ?? [];
              $isSelected = (string) $account['account_number'] === $selectedReference;
              $approvedNotActive = $account['application_status'] === 'Approved' && $account['status'] !== 'Active';
              $isRejected = $account['application_status'] === 'Rejected';
              $appLabel = $approvedNotActive ? 'Approved - awaiting activation' : $appState['label'];
              $heroClass = $account['status'] === 'Active' ? 'is-active' : ($isRejected ? 'is-rejected' : ($approvedNotActive ? 'is-approved' : ($account['application_status'] === 'Under Review' ? 'is-review' : 'is-pending')));
            ?>
            <article class="sf-portal-card <?= $heroClass ?><?= $isSelected ? ' is-selected' : '' ?>">
              <div class="sf-portal-hero">
                <div>
                  <div class="sf-portal-ref-row">
                    <span class="sf-eyebrow">Application reference</span>
                    <?php if ($isSelected): ?><span class="sf-portal-current">Current verification</span><?php endif; ?>
                  </div>
                  <h2><?= htmlspecialchars((string) $account['account_number'], ENT_QUOTES, 'UTF-8') ?></h2>
                  <p class="sf-portal-plan"><?= htmlspecialchars((string) $account['service_name'], ENT_QUOTES, 'UTF-8') ?> · <?= ApplicationStatus::money($account['monthly_rate']) ?> / month</p>
                </div>
                <div class="sf-portal-state">
                  <span class="sf-status-chip <?= $appState['chip'] ?>"><span></span><?= htmlspecialchars($appLabel, ENT_QUOTES, 'UTF-8') ?></span>
                  <span class="sf-status-chip <?= $serviceState['chip'] ?>"><span></span><?= htmlspecialchars($serviceState['label'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
              </div>

              <div class="sf-portal-message <?= $isRejected ? 'is-danger' : ($approvedNotActive ? 'is-warning' : '') ?>">
                <?php if ($account['status'] === 'Active'): ?>
                  <strong>Your internet service is active.</strong>
                  <p>Your service was activated on <?= htmlspecialchars(ApplicationStatus::dateTime($account['activated_at']), ENT_QUOTES, 'UTF-8') ?>. Billing statements are managed by the SpeedFast office.</p>
                <?php elseif ($approvedNotActive): ?>
                  <strong>Your application is approved, but your internet service is not active yet.</strong>
                  <p>Please wait for the installation schedule and final activation by our team. Approval alone does not start the service or monthly billing.</p>
                <?php elseif ($isRejected): ?>
                  <strong>This application was not approved.</strong>
                  <p>Please review the administrator's reason below. You may contact our office if you need clarification or would like to discuss the available options.</p>
                <?php elseif ($account['application_status'] === 'Under Review'): ?>
                  <strong>Your application is under review.</strong>
                  <p>Our administration team is evaluating your details. No action is required from you right now.</p>
                <?php else: ?>
                  <strong>Your application is waiting for approval.</strong>
                  <p>Our team will review your details and notify you by email once a decision is recorded. No service is active while the application is pending.</p>
                <?php endif; ?>
              </div>

              <dl class="sf-portal-details">
                <div><dt>Plan</dt><dd><?= htmlspecialchars((string) $account['service_name'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                <div><dt>Monthly fee</dt><dd><?= ApplicationStatus::money($account['monthly_rate']) ?></dd></div>
                <div><dt>Submitted</dt><dd><?= htmlspecialchars(ApplicationStatus::dateTime($submitted), ENT_QUOTES, 'UTF-8') ?></dd></div>
                <div><dt>Application status</dt><dd><?= htmlspecialchars((string) $account['application_status'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                <?php if ($account['reviewed_at']): ?><div><dt>Decision date</dt><dd><?= htmlspecialchars(ApplicationStatus::dateTime($account['reviewed_at']), ENT_QUOTES, 'UTF-8') ?></dd></div><?php endif; ?>
                <?php if ($account['activated_at']): ?><div><dt>Service activated</dt><dd><?= htmlspecialchars(ApplicationStatus::dateTime($account['activated_at']), ENT_QUOTES, 'UTF-8') ?></dd></div><?php endif; ?>
                <div><dt>Service start</dt><dd><?= $account['status'] === 'Active' ? htmlspecialchars(ApplicationStatus::date($account['start_date']), ENT_QUOTES, 'UTF-8') : 'Not active yet' ?></dd></div>
              </dl>

              <?php if ($account['rejection_reason']): ?>
                <div class="sf-portal-reason">
                  <strong>Reason for the decision</strong>
                  <p><?= nl2br(htmlspecialchars((string) $account['rejection_reason'], ENT_QUOTES, 'UTF-8')) ?></p>
                </div>
              <?php endif; ?>
              <?php if ($account['decision_remarks']): ?>
                <div class="sf-portal-remarks">
                  <strong>Administrator remarks</strong>
                  <p><?= nl2br(htmlspecialchars((string) $account['decision_remarks'], ENT_QUOTES, 'UTF-8')) ?></p>
                </div>
              <?php endif; ?>

              <div class="sf-portal-notifications">
                <strong>Notification status</strong>
                <?php if (!$accountNotifications): ?>
                  <p>No decision notification has been recorded for this application<?= $account['application_status'] === 'Pending' || $account['application_status'] === 'Under Review' ? ' yet.' : '.' ?></p>
                <?php else: ?>
                  <div class="sf-portal-notification-chips">
                    <?php foreach ($accountNotifications as $notification): ?>
                      <?php $nState = ApplicationStatus::notification((string) $notification['status']); ?>
                      <span class="sf-notification-chip">
                        <b><?= htmlspecialchars(strtoupper((string) $notification['channel']), ENT_QUOTES, 'UTF-8') ?></b>
                        <span class="sf-status-chip <?= $nState['chip'] ?>"><span></span><?= htmlspecialchars($nState['label'], ENT_QUOTES, 'UTF-8') ?></span>
                      </span>
                    <?php endforeach; ?>
                  </div>
                  <?php if (in_array('failed', array_column($accountNotifications, 'status'), true)): ?>
                    <p class="sf-portal-retry-note">One or more notifications could not be delivered. Our administration team can retry it without changing your application decision.</p>
                  <?php endif; ?>
                  <?php if (in_array('simulated', array_column($accountNotifications, 'status'), true)): ?>
                    <p class="sf-portal-retry-note">SMS messages in this environment are locally simulated for development and are not delivered to a mobile network.</p>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>

        <section class="sf-portal-support sf-panel">
          <div>
            <span class="sf-eyebrow">Need assistance?</span>
            <h2>We're here to help.</h2>
            <p>If you have questions about your application, installation schedule, or the decision shown above, contact the SpeedFast office during business hours.</p>
          </div>
          <div class="sf-portal-support-actions">
            <a class="sf-btn sf-btn-primary" href="mailto:<?= htmlspecialchars((string) $brand['support_email'], ENT_QUOTES, 'UTF-8') ?>">Email support</a>
            <a class="sf-btn sf-btn-ghost" href="tel:<?= htmlspecialchars((string) preg_replace('/[^\d+]/', '', (string) $brand['support_phone']), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $brand['support_phone'], ENT_QUOTES, 'UTF-8') ?></a>
          </div>
        </section>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</main>
<?php include __DIR__ . '/footer.php'; ?>
