<?php
// modules/accounts/application_view.php - Full subscription application review.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../config/csrf.php';
if (!is_logged_in()) {
    redirect(base_url() . 'index.php?page=signin');
}
if (!is_admin()) {
    http_response_code(403);
    exit('Admin access required.');
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../app/services/bootstrap.php';

$accountId = (int) (filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0);
if ($accountId < 1) {
    http_response_code(404);
    exit('Application not found.');
}

$notifications = new NotificationService($conn);
$service = new SubscriptionApplicationService($conn, $notifications);
$application = $service->findApplication($accountId);
if (!$application) {
    http_response_code(404);
    exit('Application not found.');
}

$applicationNotifications = $notifications->forAccount($accountId);
$applicationFlash = $_SESSION['application_flash'] ?? null;
$notificationFlash = $_SESSION['notification_flash'] ?? null;
unset($_SESSION['application_flash'], $_SESSION['notification_flash']);

$appState = ApplicationStatus::application((string) $application['application_status']);
$serviceState = ApplicationStatus::service((string) $application['status']);
$appLabel = $application['application_status'] === 'Approved' && $application['status'] === 'Pending'
    ? 'Approved - awaiting activation'
    : $appState['label'];
$appMessage = $application['status'] === 'Active'
    ? 'The application was approved and the internet service is active.'
    : $appState['message'];
$canDecide = in_array($application['application_status'], ['Pending', 'Under Review'], true)
    && $application['status'] === 'Pending';
$canActivate = $application['application_status'] === 'Approved' && $application['status'] === 'Pending';
$submitted = $application['submitted_at'] ?: $application['start_date'];
$reference = (string) ($application['account_number'] ?? ('#' . $accountId));

$page_title = 'Review application ' . $reference;
include __DIR__ . '/../../src/header.php';
?>
<main class="sf-page" id="main-content">
  <div class="sf-page-inner">
    <section class="sf-page-heading">
      <div>
        <span class="sf-eyebrow">Application review</span>
        <h1><?= htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') ?></h1>
        <p>Review the customer and plan details. Record one final decision, then activate service only after installation is complete.</p>
      </div>
      <div class="sf-heading-actions">
        <a href="/SPEEDFAST/modules/accounts/applications.php" class="sf-btn sf-btn-ghost">← Applications</a>
        <a href="/SPEEDFAST/modules/notifications/index.php" class="sf-btn sf-btn-ghost">Notification log</a>
      </div>
    </section>

    <?php if (is_array($applicationFlash) && !empty($applicationFlash['message'])): ?>
      <div class="sf-inline-alert <?= ($applicationFlash['type'] ?? '') === 'success' ? 'success' : 'error' ?>" role="<?= ($applicationFlash['type'] ?? '') === 'success' ? 'status' : 'alert' ?>">
        <span aria-hidden="true"><?= ($applicationFlash['type'] ?? '') === 'success' ? '✓' : '!' ?></span>
        <div><?= htmlspecialchars((string) $applicationFlash['message'], ENT_QUOTES, 'UTF-8') ?></div>
      </div>
      <?php if (!empty($applicationFlash['notifications']) && is_array($applicationFlash['notifications'])): ?>
        <div class="sf-notification-results" role="status">
          <?php foreach ($applicationFlash['notifications'] as $result): ?>
            <?php $ok = !empty($result['success']); ?>
            <div class="sf-notification-result <?= $ok ? 'is-success' : 'is-error' ?>">
              <strong><?= htmlspecialchars(ucfirst((string) ($result['channel'] ?? 'notification')), ENT_QUOTES, 'UTF-8') ?>:</strong>
              <span><?= htmlspecialchars((string) ($result['message'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
              <?php if (!empty($result['error'])): ?><small><?= htmlspecialchars((string) $result['error'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
            </div>
          <?php endforeach; ?>
          <?php if (($applicationFlash['type'] ?? '') === 'success'): ?>
            <p class="sf-notification-result-note">A delivery failure never reverses an approval or rejection. Use the notification panel to retry a failed channel.</p>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>

    <?php if (is_array($notificationFlash) && !empty($notificationFlash['message'])): ?>
      <div class="sf-inline-alert <?= ($notificationFlash['type'] ?? '') === 'success' ? 'success' : 'error' ?>" role="<?= ($notificationFlash['type'] ?? '') === 'success' ? 'status' : 'alert' ?>">
        <span aria-hidden="true"><?= ($notificationFlash['type'] ?? '') === 'success' ? '✓' : '!' ?></span>
        <div><?= htmlspecialchars((string) $notificationFlash['message'], ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    <?php endif; ?>

    <section class="sf-app-hero sf-panel">
      <div class="sf-app-hero-main">
        <span class="sf-eyebrow">Application status</span>
        <div class="sf-app-hero-status">
          <h2><?= htmlspecialchars($appLabel, ENT_QUOTES, 'UTF-8') ?></h2>
          <span class="sf-status-chip <?= $appState['chip'] ?>"><span></span><?= htmlspecialchars((string) $application['application_status'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <p><?= htmlspecialchars($appMessage, ENT_QUOTES, 'UTF-8') ?></p>
      </div>
      <div class="sf-app-hero-meta">
        <div><span>Service state</span><strong class="sf-status-chip <?= $serviceState['chip'] ?>"><span></span><?= htmlspecialchars($serviceState['label'], ENT_QUOTES, 'UTF-8') ?></strong></div>
        <div><span>Submitted</span><strong><?= htmlspecialchars(ApplicationStatus::date($submitted), ENT_QUOTES, 'UTF-8') ?></strong></div>
        <div><span>Plan</span><strong><?= htmlspecialchars((string) $application['service_name'], ENT_QUOTES, 'UTF-8') ?></strong></div>
        <div><span>Monthly fee</span><strong><?= ApplicationStatus::money($application['monthly_rate']) ?></strong></div>
      </div>
    </section>

    <?php if ($application['application_status'] === 'Approved' && $application['status'] === 'Pending'): ?>
      <div class="sf-inline-alert warning" role="status">
        <span aria-hidden="true">!</span>
        <div><strong>Approved but not active.</strong> The customer is not an active subscriber yet and is not included in billing until you complete the activation step below.</div>
      </div>
    <?php endif; ?>

    <div class="sf-app-detail-grid">
      <div class="sf-app-detail-main">
        <section class="sf-panel">
          <div class="sf-panel-heading">
            <div><h2 class="sf-panel-title">Customer and installation details</h2><p class="sf-panel-subtitle">Submitted through the public application form.</p></div>
            <span class="sf-panel-icon" aria-hidden="true">
              <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            </span>
          </div>
          <dl class="sf-detail-list">
            <div><dt>Customer name</dt><dd><?= htmlspecialchars((string) $application['full_name'], ENT_QUOTES, 'UTF-8') ?></dd></div>
            <div><dt>Email address</dt><dd><a href="mailto:<?= htmlspecialchars((string) $application['email'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $application['email'], ENT_QUOTES, 'UTF-8') ?></a></dd></div>
            <div><dt>Contact number</dt><dd><a href="tel:<?= htmlspecialchars((string) $application['contact_no'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $application['contact_no'], ENT_QUOTES, 'UTF-8') ?></a></dd></div>
            <div><dt>Birthdate</dt><dd><?= htmlspecialchars(ApplicationStatus::date($application['birthdate']), ENT_QUOTES, 'UTF-8') ?></dd></div>
            <div class="is-full"><dt>Installation address</dt><dd><?= htmlspecialchars((string) $application['address'], ENT_QUOTES, 'UTF-8') ?></dd></div>
            <div><dt>Customer record</dt><dd><span class="sf-status-chip <?= $application['customer_status'] === 'active' ? 'success' : 'neutral' ?>"><span></span><?= htmlspecialchars(ucfirst((string) $application['customer_status']), ENT_QUOTES, 'UTF-8') ?></span></dd></div>
            <div><dt>Application reference</dt><dd class="sf-account-number"><?= htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') ?></dd></div>
          </dl>
        </section>

        <section class="sf-panel">
          <div class="sf-panel-heading">
            <div><h2 class="sf-panel-title">Plan requested</h2><p class="sf-panel-subtitle">Current service catalog details at the time of review.</p></div>
            <span class="sf-plan-badge"><?= ApplicationStatus::money($application['monthly_rate']) ?> / month</span>
          </div>
          <div class="sf-plan-review">
            <div>
              <h3><?= htmlspecialchars((string) $application['service_name'], ENT_QUOTES, 'UTF-8') ?></h3>
              <p><?= htmlspecialchars((string) $application['description'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div class="sf-plan-review-price"><strong><?= ApplicationStatus::money($application['monthly_rate']) ?></strong><span>monthly service fee</span></div>
          </div>
        </section>

        <section class="sf-panel">
          <div class="sf-panel-heading">
            <div><h2 class="sf-panel-title">Application timeline</h2><p class="sf-panel-subtitle">Recorded review and activation history.</p></div>
          </div>
          <ol class="sf-timeline">
            <li class="is-complete">
              <span class="sf-timeline-dot" aria-hidden="true"></span>
              <div><strong>Application submitted</strong><p><?= htmlspecialchars(ApplicationStatus::dateTime($submitted), ENT_QUOTES, 'UTF-8') ?></p></div>
            </li>
            <li class="<?= in_array($application['application_status'], ['Under Review', 'Approved', 'Rejected'], true) ? 'is-complete' : 'is-current' ?>">
              <span class="sf-timeline-dot" aria-hidden="true"></span>
              <div><strong>Administrator review</strong><p><?= $application['application_status'] === 'Pending' ? 'Waiting for review' : 'Review started by ' . htmlspecialchars((string) ($application['reviewer_username'] ?? 'an administrator'), ENT_QUOTES, 'UTF-8') ?></p></div>
            </li>
            <li class="<?= in_array($application['application_status'], ['Approved', 'Rejected'], true) ? 'is-complete' : '' ?>">
              <span class="sf-timeline-dot" aria-hidden="true"></span>
              <div>
                <strong><?= $application['application_status'] === 'Rejected' ? 'Application rejected' : 'Decision recorded' ?></strong>
                <p><?= $application['reviewed_at'] ? htmlspecialchars(ApplicationStatus::dateTime($application['reviewed_at']), ENT_QUOTES, 'UTF-8') : 'No decision recorded yet' ?><?= $application['reviewer_username'] ? ' · ' . htmlspecialchars((string) $application['reviewer_username'], ENT_QUOTES, 'UTF-8') : '' ?></p>
              </div>
            </li>
            <li class="<?= $application['status'] === 'Active' ? 'is-complete' : '' ?>">
              <span class="sf-timeline-dot" aria-hidden="true"></span>
              <div><strong>Service activation</strong><p><?= $application['activated_at'] ? htmlspecialchars(ApplicationStatus::dateTime($application['activated_at']), ENT_QUOTES, 'UTF-8') : 'Not activated' ?></p></div>
            </li>
          </ol>
        </section>

        <?php if ($application['reviewed_at'] || $application['decision_remarks'] || $application['rejection_reason']): ?>
          <section class="sf-panel">
            <div class="sf-panel-heading"><div><h2 class="sf-panel-title">Recorded decision</h2><p class="sf-panel-subtitle">This decision is retained in the application history.</p></div></div>
            <dl class="sf-detail-list">
              <div><dt>Decision</dt><dd><span class="sf-status-chip <?= $appState['chip'] ?>"><span></span><?= htmlspecialchars((string) $application['application_status'], ENT_QUOTES, 'UTF-8') ?></span></dd></div>
              <div><dt>Reviewed by</dt><dd><?= htmlspecialchars((string) ($application['reviewer_username'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></dd></div>
              <div><dt>Decision date and time</dt><dd><?= htmlspecialchars(ApplicationStatus::dateTime($application['reviewed_at']), ENT_QUOTES, 'UTF-8') ?></dd></div>
              <?php if ($application['rejection_reason']): ?><div class="is-full"><dt>Rejection reason</dt><dd><?= nl2br(htmlspecialchars((string) $application['rejection_reason'], ENT_QUOTES, 'UTF-8')) ?></dd></div><?php endif; ?>
              <?php if ($application['decision_remarks']): ?><div class="is-full"><dt>Administrator remarks</dt><dd><?= nl2br(htmlspecialchars((string) $application['decision_remarks'], ENT_QUOTES, 'UTF-8')) ?></dd></div><?php endif; ?>
            </dl>
          </section>
        <?php endif; ?>
      </div>

      <aside class="sf-app-detail-side">
        <?php if ($canDecide): ?>
          <section class="sf-panel sf-action-card sf-action-approve">
            <div class="sf-panel-heading"><div><h2 class="sf-panel-title">Approve application</h2><p class="sf-panel-subtitle">Records the approval and notifies the customer. Service stays pending.</p></div></div>
            <form method="POST" action="/SPEEDFAST/handlers/application_decision.php" data-confirm="Approve application <?= htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') ?>? This records the decision but does not activate the internet service." data-confirm-title="Approve this application?" data-confirm-button="Yes, approve" data-confirm-tone="success">
              <?= csrf_field() ?>
              <input type="hidden" name="account_id" value="<?= (int) $application['account_id'] ?>">
              <input type="hidden" name="decision" value="approve">
              <div class="sf-field">
                <label for="approve_remarks">Approval remarks <span class="sf-field-optional">(optional)</span></label>
                <textarea id="approve_remarks" name="remarks" maxlength="2000" placeholder="Example: Approved for installation scheduling. Our team will contact you."></textarea>
                <small class="sf-field-hint">These remarks are shown to the customer in the email and tracking page.</small>
              </div>
              <button type="submit" class="sf-btn sf-btn-success sf-btn-block">Approve application</button>
            </form>
          </section>

          <?php if ($application['application_status'] === 'Pending'): ?>
            <section class="sf-panel sf-action-card">
              <form method="POST" action="/SPEEDFAST/handlers/application_decision.php" data-confirm="Mark application <?= htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') ?> as under review? No customer notification is sent." data-confirm-title="Mark under review?" data-confirm-button="Mark under review">
                <?= csrf_field() ?>
                <input type="hidden" name="account_id" value="<?= (int) $application['account_id'] ?>">
                <input type="hidden" name="decision" value="review">
                <button type="submit" class="sf-btn sf-btn-ghost sf-btn-block">Mark as under review</button>
              </form>
            </section>
          <?php endif; ?>

          <section class="sf-panel sf-action-card sf-action-reject">
            <div class="sf-panel-heading"><div><h2 class="sf-panel-title">Reject application</h2><p class="sf-panel-subtitle">A rejection reason is required and will be sent to the customer.</p></div></div>
            <form method="POST" action="/SPEEDFAST/handlers/application_decision.php" data-confirm="Reject application <?= htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') ?>? The customer will receive the rejection reason by email and simulated SMS. This cannot be undone." data-confirm-title="Reject this application?" data-confirm-button="Yes, reject" data-confirm-tone="danger">
              <?= csrf_field() ?>
              <input type="hidden" name="account_id" value="<?= (int) $application['account_id'] ?>">
              <input type="hidden" name="decision" value="reject">
              <div class="sf-field">
                <label for="rejection_reason">Rejection reason <span class="sf-required">*</span></label>
                <textarea id="rejection_reason" name="rejection_reason" minlength="10" maxlength="2000" required placeholder="Explain why this application cannot be approved. This text is sent to the customer."></textarea>
                <small class="sf-field-hint">At least 10 characters. Be clear, factual, and respectful.</small>
              </div>
              <div class="sf-field">
                <label for="reject_remarks">Additional remarks <span class="sf-field-optional">(optional)</span></label>
                <textarea id="reject_remarks" name="remarks" maxlength="2000" placeholder="Optional next steps or office contact instructions."></textarea>
              </div>
              <button type="submit" class="sf-btn sf-btn-danger sf-btn-block">Reject application</button>
            </form>
          </section>
        <?php elseif ($canActivate): ?>
          <section class="sf-panel sf-action-card sf-action-activate">
            <div class="sf-panel-heading"><div><h2 class="sf-panel-title">Activate service</h2><p class="sf-panel-subtitle">Only use this after installation has been completed.</p></div></div>
            <div class="sf-activation-note">
              <strong>This changes the service from pending to active.</strong>
              <p>The customer becomes an active subscriber, the service start date is set to today, and the account can enter the billing cycle.</p>
            </div>
            <form method="POST" action="/SPEEDFAST/handlers/application_activate.php" data-confirm="Confirm that installation is complete and activate service for <?= htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') ?>? This makes the customer an active subscriber and allows billing." data-confirm-title="Activate internet service?" data-confirm-button="Yes, activate service" data-confirm-tone="success">
              <?= csrf_field() ?>
              <input type="hidden" name="account_id" value="<?= (int) $application['account_id'] ?>">
              <button type="submit" class="sf-btn sf-btn-primary sf-btn-block">Mark installation complete and activate</button>
            </form>
          </section>
        <?php else: ?>
          <section class="sf-panel sf-action-card">
            <div class="sf-panel-heading"><div><h2 class="sf-panel-title">Review complete</h2><p class="sf-panel-subtitle">This application is no longer awaiting a decision.</p></div></div>
            <p class="sf-action-copy"><?= $application['status'] === 'Active' ? 'The internet service is active. No further review action is required.' : 'The recorded decision is final. Contact the system administrator if a correction is required.' ?></p>
          </section>
        <?php endif; ?>

        <section class="sf-panel" id="notifications">
          <div class="sf-panel-heading">
            <div><h2 class="sf-panel-title">Notifications</h2><p class="sf-panel-subtitle">Email and SMS records for the customer decision.</p></div>
            <a class="sf-text-link" href="/SPEEDFAST/modules/notifications/index.php?q=<?= rawurlencode($reference) ?>">Open log →</a>
          </div>
          <?php if (!$applicationNotifications): ?>
            <div class="sf-empty-state is-compact">
              <span aria-hidden="true">⌁</span>
              <strong>No notifications yet</strong>
              <p>Email and SMS records are created when the application is approved or rejected.</p>
            </div>
          <?php else: ?>
            <div class="sf-notification-list">
              <?php foreach ($applicationNotifications as $notification): ?>
                <?php
                  $notificationState = ApplicationStatus::notification((string) $notification['status']);
                  $retryable = ApplicationStatus::notificationRetryable($notification);
                  $preview = $notification['channel'] === 'email'
                      ? ($notification['alt_body'] ?: strip_tags((string) $notification['body']))
                      : (string) $notification['body'];
                ?>
                <article class="sf-notification-row">
                  <div class="sf-notification-head">
                    <div>
                      <strong><?= htmlspecialchars(ucfirst((string) $notification['channel']), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars(ApplicationStatus::event((string) $notification['event_type']), ENT_QUOTES, 'UTF-8') ?></strong>
                      <span class="sf-table-secondary"><?= htmlspecialchars((string) $notification['recipient'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <span class="sf-status-chip <?= $notificationState['chip'] ?>"><span></span><?= htmlspecialchars($notificationState['label'], ENT_QUOTES, 'UTF-8') ?></span>
                  </div>
                  <div class="sf-notification-meta">
                    <span>Attempts: <?= (int) $notification['attempt_count'] ?></span>
                    <span>Queued: <?= htmlspecialchars(ApplicationStatus::dateTime($notification['queued_at']), ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if ($notification['last_attempt_at']): ?><span>Last try: <?= htmlspecialchars(ApplicationStatus::dateTime($notification['last_attempt_at']), ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                    <?php if ($notification['sent_at']): ?><span><?= $notification['status'] === 'simulated' ? 'Simulated' : 'Sent' ?>: <?= htmlspecialchars(ApplicationStatus::dateTime($notification['sent_at']), ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                  </div>
                  <?php if (!empty($notification['error_message'])): ?>
                    <div class="sf-notification-error"><?= htmlspecialchars((string) $notification['error_message'], ENT_QUOTES, 'UTF-8') ?></div>
                  <?php endif; ?>
                  <?php if ($retryable): ?>
                    <form method="POST" action="/SPEEDFAST/handlers/application_notification_retry.php" class="sf-notification-retry" data-confirm="Retry this <?= htmlspecialchars((string) $notification['channel'], ENT_QUOTES, 'UTF-8') ?> notification? The application decision will not change." data-confirm-title="Retry notification?" data-confirm-button="Retry delivery">
                      <?= csrf_field() ?>
                      <input type="hidden" name="notification_id" value="<?= (int) $notification['notification_id'] ?>">
                      <input type="hidden" name="account_id" value="<?= (int) $application['account_id'] ?>">
                      <input type="hidden" name="return_to" value="application">
                      <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm">Retry delivery</button>
                    </form>
                  <?php endif; ?>
                  <details class="sf-notification-preview">
                    <summary>Preview stored content</summary>
                    <pre><?= htmlspecialchars(trim($preview), ENT_QUOTES, 'UTF-8') ?></pre>
                  </details>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <?php if ($applicationNotifications && in_array('simulated', array_column($applicationNotifications, 'status'), true)): ?>
            <div class="sf-simulator-note"><strong>Local SMS simulation.</strong> Simulated messages are stored in the admin outbox only. They were not delivered to a mobile network and did not use SMS credits.</div>
          <?php endif; ?>
        </section>
      </aside>
    </div>
  </div>
</main>
<?php include __DIR__ . '/../../src/footer.php'; ?>
