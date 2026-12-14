<?php
// modules/notifications/index.php - Admin notification ledger, retry controls,
// and local SMS simulator outbox.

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

$flash = $_SESSION['notification_flash'] ?? null;
unset($_SESSION['notification_flash']);

$statusCounts = ['pending' => 0, 'sending' => 0, 'sent' => 0, 'simulated' => 0, 'failed' => 0, 'skipped' => 0];
$countResult = $conn->query('SELECT status, COUNT(*) AS total FROM application_notifications GROUP BY status');
while ($row = $countResult->fetch_assoc()) {
    if (array_key_exists($row['status'], $statusCounts)) {
        $statusCounts[$row['status']] = (int) $row['total'];
    }
}
$totalNotifications = array_sum($statusCounts);

$allowedStatuses = [
    'all' => 'All statuses',
    'pending' => 'Queued',
    'sending' => 'Sending',
    'sent' => 'Sent',
    'simulated' => 'Simulated (not delivered)',
    'failed' => 'Failed',
    'skipped' => 'Skipped',
];
$allowedChannels = ['all' => 'All channels', 'email' => 'Email', 'sms' => 'SMS'];

$statusFilter = query_string('status', 'all');
$channelFilter = query_string('channel', 'all');
$search = query_string('q');
$pageNumber = max(1, (int) (filter_input(INPUT_GET, 'p', FILTER_VALIDATE_INT) ?: 1));
$perPage = 30;

if (!array_key_exists($statusFilter, $allowedStatuses)) {
    $statusFilter = 'all';
}
if (!array_key_exists($channelFilter, $allowedChannels)) {
    $channelFilter = 'all';
}

$where = ['1 = 1'];
$params = [];
$types = '';
if ($statusFilter !== 'all') {
    $where[] = 'n.status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}
if ($channelFilter !== 'all') {
    $where[] = 'n.channel = ?';
    $params[] = $channelFilter;
    $types .= 's';
}
if ($search !== '') {
    $where[] = '(n.recipient LIKE ? OR a.account_number LIKE ? OR c.full_name LIKE ? OR c.email LIKE ?)';
    $like = '%' . $search . '%';
    for ($i = 0; $i < 4; $i++) {
        $params[] = $like;
        $types .= 's';
    }
}
$whereSql = ' WHERE ' . implode(' AND ', $where);

$countStmt = $conn->prepare(
    'SELECT COUNT(*) AS total
     FROM application_notifications n
     JOIN accounts a ON n.account_id = a.account_id
     JOIN customers c ON a.customer_id = c.customer_id' . $whereSql
);
if ($params) {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$totalRows = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$countStmt->close();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$pageNumber = min($pageNumber, $totalPages);
$offset = ($pageNumber - 1) * $perPage;

$listStmt = $conn->prepare(
    'SELECT n.*, a.account_number, a.application_status, a.status AS service_status,
            c.full_name, c.email, s.service_name
     FROM application_notifications n
     JOIN accounts a ON n.account_id = a.account_id
     JOIN customers c ON a.customer_id = c.customer_id
     JOIN services s ON a.service_id = s.service_id' . $whereSql . '
     ORDER BY n.notification_id DESC
     LIMIT ? OFFSET ?'
);
$listTypes = $types . 'ii';
$listParams = array_merge($params, [$perPage, $offset]);
$listStmt->bind_param($listTypes, ...$listParams);
$listStmt->execute();
$notificationRows = $listStmt->get_result();
$listStmt->close();

$outboxResult = $conn->query(
    "SELECT n.*, a.account_number, c.full_name
     FROM application_notifications n
     JOIN accounts a ON n.account_id = a.account_id
     JOIN customers c ON a.customer_id = c.customer_id
     WHERE n.channel = 'sms'
     ORDER BY n.notification_id DESC
     LIMIT 8"
);

$filterUrl = static function (array $overrides = []) use ($statusFilter, $channelFilter, $search): string {
    $query = array_merge(['status' => $statusFilter, 'channel' => $channelFilter, 'q' => $search], $overrides);
    $query = array_filter($query, static fn($value): bool => $value !== '' && $value !== null);
    return '/SPEEDFAST/modules/notifications/index.php?' . http_build_query($query);
};

$page_title = 'Notification log';
include __DIR__ . '/../../src/header.php';
?>
<main class="sf-page" id="main-content">
  <div class="sf-page-inner">
    <section class="sf-page-heading">
      <div>
        <span class="sf-eyebrow">Delivery tracking</span>
        <h1>Notification log</h1>
        <p>Every approval and rejection creates one email and one SMS record. Failed deliveries can be retried without changing the application decision.</p>
      </div>
      <div class="sf-heading-actions">
        <a href="/SPEEDFAST/modules/accounts/applications.php" class="sf-btn sf-btn-primary">Applications</a>
        <a href="/SPEEDFAST/modules/accounts/dashboard.php" class="sf-btn sf-btn-ghost">← Dashboard</a>
      </div>
    </section>

    <?php if (is_array($flash) && !empty($flash['message'])): ?>
      <div class="sf-inline-alert <?= ($flash['type'] ?? '') === 'success' ? 'success' : 'error' ?>" role="<?= ($flash['type'] ?? '') === 'success' ? 'status' : 'alert' ?>">
        <span aria-hidden="true"><?= ($flash['type'] ?? '') === 'success' ? '✓' : '!' ?></span>
        <div><?= htmlspecialchars((string) $flash['message'], ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    <?php endif; ?>

    <?php if ($statusCounts['failed'] > 0): ?>
      <div class="sf-inline-alert error" role="alert">
        <span aria-hidden="true">!</span>
        <div><strong><?= number_format($statusCounts['failed']) ?> notification<?= $statusCounts['failed'] === 1 ? ' needs' : 's need' ?> attention.</strong> Use the retry action beside a failed record. The underlying application decision is unaffected.</div>
      </div>
    <?php endif; ?>

    <section class="sf-notification-summary" aria-label="Notification totals">
      <div><span>Total records</span><strong><?= number_format($totalNotifications) ?></strong></div>
      <div><span>Delivered</span><strong><?= number_format($statusCounts['sent']) ?></strong></div>
      <div><span>Simulated SMS</span><strong><?= number_format($statusCounts['simulated']) ?></strong></div>
      <div><span>Queued / sending</span><strong><?= number_format($statusCounts['pending'] + $statusCounts['sending']) ?></strong></div>
      <div class="<?= $statusCounts['failed'] > 0 ? 'is-danger' : '' ?>"><span>Failed</span><strong><?= number_format($statusCounts['failed']) ?></strong></div>
    </section>

    <div class="sf-inline-alert warning sf-simulator-banner" role="note">
      <span aria-hidden="true">!</span>
      <div><strong>Development SMS simulation — not delivered.</strong> SMS records marked “Simulated” were generated locally. They are visible only in this admin outbox and were not sent to a mobile network. Email delivery uses the existing Gmail SMTP configuration.</div>
    </div>

    <form class="sf-filter-bar" method="GET" action="/SPEEDFAST/modules/notifications/index.php" role="search">
      <div class="sf-filter-grid">
        <div class="sf-field">
          <label for="q">Search notifications</label>
          <input type="search" id="q" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Reference, customer, email, or recipient">
        </div>
        <div class="sf-field">
          <label for="status">Delivery status</label>
          <select id="status" name="status">
            <?php foreach ($allowedStatuses as $key => $label): ?>
              <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="sf-field">
          <label for="channel">Channel</label>
          <select id="channel" name="channel">
            <?php foreach ($allowedChannels as $key => $label): ?>
              <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" <?= $channelFilter === $key ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="sf-filter-actions">
          <button type="submit" class="sf-btn sf-btn-primary">Apply filters</button>
          <a href="/SPEEDFAST/modules/notifications/index.php" class="sf-btn sf-btn-ghost">Reset</a>
        </div>
      </div>
    </form>

    <section class="sf-panel sf-table-panel">
      <div class="sf-panel-heading">
        <div><h2 class="sf-panel-title">Delivery records</h2><p class="sf-panel-subtitle"><?= number_format($totalRows) ?> record<?= $totalRows === 1 ? '' : 's' ?> in this view.</p></div>
      </div>

      <?php if ($totalRows > 0): ?>
        <div class="sf-table-scroll">
          <table class="sf-data-table">
            <thead>
              <tr>
                <th scope="col">Queued</th>
                <th scope="col">Application</th>
                <th scope="col">Event / channel</th>
                <th scope="col">Recipient</th>
                <th scope="col">Status</th>
                <th scope="col">Attempts</th>
                <th scope="col">Last attempt</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
            <?php while ($row = $notificationRows->fetch_assoc()): ?>
              <?php
                $state = ApplicationStatus::notification((string) $row['status']);
                $retryable = ApplicationStatus::notificationRetryable($row);
                $preview = $row['channel'] === 'email'
                    ? ($row['alt_body'] ?: strip_tags((string) $row['body']))
                    : (string) $row['body'];
              ?>
              <tr>
                <td><span class="sf-table-primary"><?= htmlspecialchars(ApplicationStatus::dateTime($row['queued_at']), ENT_QUOTES, 'UTF-8') ?></span></td>
                <td>
                  <a class="sf-table-primary" href="/SPEEDFAST/modules/accounts/application_view.php?id=<?= (int) $row['account_id'] ?>"><?= htmlspecialchars((string) $row['account_number'], ENT_QUOTES, 'UTF-8') ?></a>
                  <span class="sf-table-secondary"><?= htmlspecialchars((string) $row['full_name'], ENT_QUOTES, 'UTF-8') ?></span>
                </td>
                <td>
                  <span class="sf-table-primary"><?= htmlspecialchars(ApplicationStatus::event((string) $row['event_type']), ENT_QUOTES, 'UTF-8') ?></span>
                  <span class="sf-table-secondary"><?= htmlspecialchars(strtoupper((string) $row['channel']), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string) $row['provider'], ENT_QUOTES, 'UTF-8') ?></span>
                </td>
                <td class="sf-cell-wrap"><?= htmlspecialchars((string) $row['recipient'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><span class="sf-status-chip <?= $state['chip'] ?>"><span></span><?= htmlspecialchars($state['label'], ENT_QUOTES, 'UTF-8') ?></span></td>
                <td><?= (int) $row['attempt_count'] ?></td>
                <td><?= $row['last_attempt_at'] ? htmlspecialchars(ApplicationStatus::dateTime($row['last_attempt_at']), ENT_QUOTES, 'UTF-8') : '—' ?></td>
                <td>
                  <div class="sf-table-actions">
                    <?php if ($retryable): ?>
                      <form method="POST" action="/SPEEDFAST/handlers/application_notification_retry.php" data-confirm="Retry this <?= htmlspecialchars((string) $row['channel'], ENT_QUOTES, 'UTF-8') ?> notification? The application decision will not change." data-confirm-title="Retry notification?" data-confirm-button="Retry delivery">
                        <?= csrf_field() ?>
                        <input type="hidden" name="notification_id" value="<?= (int) $row['notification_id'] ?>">
                        <input type="hidden" name="account_id" value="<?= (int) $row['account_id'] ?>">
                        <input type="hidden" name="return_to" value="notifications">
                        <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm">Retry</button>
                      </form>
                    <?php endif; ?>
                    <details class="sf-notification-preview is-inline">
                      <summary>Content</summary>
                      <pre><?= htmlspecialchars(trim($preview), ENT_QUOTES, 'UTF-8') ?></pre>
                    </details>
                  </div>
                  <?php if (!empty($row['error_message'])): ?>
                    <div class="sf-notification-error"><?= htmlspecialchars((string) $row['error_message'], ENT_QUOTES, 'UTF-8') ?></div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endwhile; ?>
            </tbody>
          </table>
        </div>

        <?php if ($totalPages > 1): ?>
          <nav class="sf-pagination" aria-label="Notification pages">
            <?php if ($pageNumber > 1): ?><a class="sf-page-link" href="<?= htmlspecialchars($filterUrl(['p' => $pageNumber - 1]), ENT_QUOTES, 'UTF-8') ?>">← Previous</a><?php else: ?><span class="sf-page-link is-disabled">← Previous</span><?php endif; ?>
            <span class="sf-page-status">Page <?= $pageNumber ?> of <?= $totalPages ?></span>
            <?php if ($pageNumber < $totalPages): ?><a class="sf-page-link" href="<?= htmlspecialchars($filterUrl(['p' => $pageNumber + 1]), ENT_QUOTES, 'UTF-8') ?>">Next →</a><?php else: ?><span class="sf-page-link is-disabled">Next →</span><?php endif; ?>
          </nav>
        <?php endif; ?>
      <?php else: ?>
        <div class="sf-empty-state">
          <span aria-hidden="true">⌁</span>
          <strong>No notification records</strong>
          <p>Records appear here after an application is approved or rejected. Notification failures never reverse a recorded decision.</p>
          <a href="/SPEEDFAST/modules/accounts/applications.php" class="sf-btn sf-btn-secondary">Go to applications</a>
        </div>
      <?php endif; ?>
    </section>

    <section class="sf-panel sf-sms-outbox">
      <div class="sf-panel-heading">
        <div>
          <h2 class="sf-panel-title">Local SMS simulator outbox</h2>
          <p class="sf-panel-subtitle">Development-only messages generated by the local simulator. Nothing here was delivered to a phone.</p>
        </div>
        <span class="sf-status-chip primary"><span></span>No network delivery</span>
      </div>
      <?php if ($outboxResult && $outboxResult->num_rows > 0): ?>
        <div class="sf-sms-list">
          <?php while ($sms = $outboxResult->fetch_assoc()): ?>
            <?php $smsState = ApplicationStatus::notification((string) $sms['status']); ?>
            <article class="sf-sms-item">
              <div class="sf-sms-head">
                <div>
                  <strong><?= htmlspecialchars((string) $sms['account_number'], ENT_QUOTES, 'UTF-8') ?></strong>
                  <span><?= htmlspecialchars((string) $sms['full_name'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars(ApplicationStatus::maskPhone((string) $sms['recipient']), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <span class="sf-status-chip <?= $smsState['chip'] ?>"><span></span><?= htmlspecialchars($smsState['label'], ENT_QUOTES, 'UTF-8') ?></span>
              </div>
              <pre class="sf-sms-body"><?= htmlspecialchars(trim((string) $sms['body']), ENT_QUOTES, 'UTF-8') ?></pre>
              <div class="sf-sms-foot">
                <span>Generated <?= htmlspecialchars(ApplicationStatus::dateTime($sms['sent_at'] ?: $sms['queued_at']), ENT_QUOTES, 'UTF-8') ?></span>
                <span><?= htmlspecialchars((string) $sms['provider'], ENT_QUOTES, 'UTF-8') ?></span>
                <?php if (!empty($sms['provider_message_id'])): ?><span><?= htmlspecialchars((string) $sms['provider_message_id'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
              </div>
            </article>
          <?php endwhile; ?>
        </div>
      <?php else: ?>
        <div class="sf-empty-state is-compact"><span aria-hidden="true">⌁</span><strong>No SMS simulations yet</strong><p>Approving or rejecting an application will generate a local SMS preview here.</p></div>
      <?php endif; ?>
    </section>
  </div>
</main>
<?php include __DIR__ . '/../../src/footer.php'; ?>
