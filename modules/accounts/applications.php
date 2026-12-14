<?php
// modules/accounts/applications.php - Admin subscription application register.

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

$flash = $_SESSION['application_flash'] ?? null;
unset($_SESSION['application_flash']);

$counts = ['Pending' => 0, 'Under Review' => 0, 'Approved' => 0, 'Rejected' => 0];
$countResult = $conn->query('SELECT application_status, COUNT(*) AS total FROM accounts GROUP BY application_status');
while ($row = $countResult->fetch_assoc()) {
    if (array_key_exists($row['application_status'], $counts)) {
        $counts[$row['application_status']] = (int) $row['total'];
    }
}

$allowedFilters = [
    'pending' => ['label' => 'Pending approval', 'sql' => "a.application_status = 'Pending'"],
    'under_review' => ['label' => 'Under review', 'sql' => "a.application_status = 'Under Review'"],
    'approved' => ['label' => 'Approved', 'sql' => "a.application_status = 'Approved'"],
    'rejected' => ['label' => 'Rejected', 'sql' => "a.application_status = 'Rejected'"],
    'active' => ['label' => 'Active service', 'sql' => "a.status = 'Active'"],
    'all' => ['label' => 'All applications', 'sql' => '1 = 1'],
];
$filter = query_string('status', 'pending');
if (!array_key_exists($filter, $allowedFilters)) {
    $filter = 'pending';
}
$search = query_string('q');
$pageNumber = (int) (filter_input(INPUT_GET, 'p', FILTER_VALIDATE_INT) ?: 1);
$pageNumber = max(1, $pageNumber);
$perPage = 20;

$where = [$allowedFilters[$filter]['sql']];
$params = [];
$types = '';
if ($search !== '') {
    $where[] = '(c.full_name LIKE ? OR c.email LIKE ? OR c.contact_no LIKE ? OR a.account_number LIKE ? OR s.service_name LIKE ?)';
    $like = '%' . $search . '%';
    for ($i = 0; $i < 5; $i++) {
        $params[] = $like;
        $types .= 's';
    }
}
$whereSql = ' WHERE ' . implode(' AND ', $where);

$countStmt = $conn->prepare(
    'SELECT COUNT(*) AS total
     FROM accounts a
     JOIN customers c ON a.customer_id = c.customer_id
     JOIN services s ON a.service_id = s.service_id' . $whereSql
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

$listSql =
    'SELECT a.account_id, a.account_number, a.start_date, a.status, a.application_status,
            a.submitted_at, a.reviewed_at, a.decision_remarks, a.rejection_reason,
            c.full_name, c.email, c.contact_no, c.address,
            s.service_name, s.monthly_rate,
            (SELECT COUNT(*) FROM application_notifications n WHERE n.account_id = a.account_id) AS notification_total,
            (SELECT COUNT(*) FROM application_notifications n WHERE n.account_id = a.account_id AND n.status = \'failed\') AS notification_failed,
            (SELECT COUNT(*) FROM application_notifications n WHERE n.account_id = a.account_id AND n.status IN (\'sent\',\'simulated\')) AS notification_delivered
     FROM accounts a
     JOIN customers c ON a.customer_id = c.customer_id
     JOIN services s ON a.service_id = s.service_id' . $whereSql . '
     ORDER BY FIELD(a.application_status, \'Pending\', \'Under Review\', \'Approved\', \'Rejected\'),
              COALESCE(a.submitted_at, a.start_date, a.reviewed_at) DESC, a.account_id DESC
     LIMIT ? OFFSET ?';
$listStmt = $conn->prepare($listSql);
$listTypes = $types . 'ii';
$listParams = array_merge($params, [$perPage, $offset]);
$listStmt->bind_param($listTypes, ...$listParams);
$listStmt->execute();
$applications = $listStmt->get_result();
$listStmt->close();

$filterUrl = static function (array $overrides = []) use ($filter, $search): string {
    $query = array_merge(['status' => $filter, 'q' => $search], $overrides);
    $query = array_filter($query, static fn($value): bool => $value !== '' && $value !== null);
    return '/SPEEDFAST/modules/accounts/applications.php?' . http_build_query($query);
};

$page_title = 'Subscription applications';
include __DIR__ . '/../../src/header.php';
?>
<main class="sf-page" id="main-content">
  <div class="sf-page-inner">
    <section class="sf-page-heading">
      <div>
        <span class="sf-eyebrow">Subscription review</span>
        <h1>Subscription applications</h1>
        <p>Review customer requests, record an approval or rejection, and track email and SMS notifications. Approval does not activate internet service.</p>
      </div>
      <div class="sf-heading-actions">
        <a href="/SPEEDFAST/modules/notifications/index.php" class="sf-btn sf-btn-ghost">Notification log</a>
        <a href="/SPEEDFAST/modules/accounts/dashboard.php" class="sf-btn sf-btn-ghost">← Dashboard</a>
      </div>
    </section>

    <?php if (is_array($flash) && !empty($flash['message'])): ?>
      <div class="sf-inline-alert <?= ($flash['type'] ?? '') === 'success' ? 'success' : 'error' ?>" role="<?= ($flash['type'] ?? '') === 'success' ? 'status' : 'alert' ?>">
        <span aria-hidden="true"><?= ($flash['type'] ?? '') === 'success' ? '✓' : '!' ?></span>
        <div><?= htmlspecialchars((string) $flash['message'], ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    <?php endif; ?>

    <section class="sf-app-counts" aria-label="Application totals">
      <a class="sf-app-count <?= $filter === 'pending' ? 'is-active' : '' ?>" href="<?= htmlspecialchars($filterUrl(['status' => 'pending', 'p' => 1]), ENT_QUOTES, 'UTF-8') ?>">
        <span>Pending approval</span>
        <strong><?= number_format($counts['Pending']) ?></strong>
        <small>Awaiting first review</small>
      </a>
      <a class="sf-app-count <?= $filter === 'under_review' ? 'is-active' : '' ?>" href="<?= htmlspecialchars($filterUrl(['status' => 'under_review', 'p' => 1]), ENT_QUOTES, 'UTF-8') ?>">
        <span>Under review</span>
        <strong><?= number_format($counts['Under Review']) ?></strong>
        <small>Currently being evaluated</small>
      </a>
      <a class="sf-app-count <?= $filter === 'approved' ? 'is-active' : '' ?>" href="<?= htmlspecialchars($filterUrl(['status' => 'approved', 'p' => 1]), ENT_QUOTES, 'UTF-8') ?>">
        <span>Approved</span>
        <strong><?= number_format($counts['Approved']) ?></strong>
        <small>Includes active services</small>
      </a>
      <a class="sf-app-count <?= $filter === 'rejected' ? 'is-active' : '' ?>" href="<?= htmlspecialchars($filterUrl(['status' => 'rejected', 'p' => 1]), ENT_QUOTES, 'UTF-8') ?>">
        <span>Rejected</span>
        <strong><?= number_format($counts['Rejected']) ?></strong>
        <small>Not approved</small>
      </a>
    </section>

    <form class="sf-filter-bar" method="GET" action="/SPEEDFAST/modules/accounts/applications.php" role="search">
      <div class="sf-filter-grid is-three">
        <div class="sf-field">
          <label for="q">Search applications</label>
          <input type="search" id="q" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Name, email, phone, reference, or plan">
        </div>
        <div class="sf-field">
          <label for="status">Application status</label>
          <select id="status" name="status">
            <?php foreach ($allowedFilters as $key => $meta): ?>
              <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" <?= $filter === $key ? 'selected' : '' ?>><?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="sf-filter-actions">
          <button type="submit" class="sf-btn sf-btn-primary">Apply filters</button>
          <a href="/SPEEDFAST/modules/accounts/applications.php" class="sf-btn sf-btn-ghost">Reset</a>
        </div>
      </div>
    </form>

    <section class="sf-panel sf-table-panel">
      <div class="sf-panel-heading">
        <div>
          <h2 class="sf-panel-title"><?= htmlspecialchars($allowedFilters[$filter]['label'], ENT_QUOTES, 'UTF-8') ?></h2>
          <p class="sf-panel-subtitle"><?= number_format($totalRows) ?> record<?= $totalRows === 1 ? '' : 's' ?> found<?= $search !== '' ? ' for “' . htmlspecialchars($search, ENT_QUOTES, 'UTF-8') . '”' : '' ?>.</p>
        </div>
        <a class="sf-text-link" href="/SPEEDFAST/modules/notifications/index.php">Delivery log →</a>
      </div>

      <?php if ($totalRows > 0): ?>
        <div class="sf-table-scroll">
          <table class="sf-data-table">
            <thead>
              <tr>
                <th scope="col">Reference</th>
                <th scope="col">Customer</th>
                <th scope="col">Plan</th>
                <th scope="col">Submitted</th>
                <th scope="col">Application</th>
                <th scope="col">Service</th>
                <th scope="col">Notifications</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
            <?php while ($row = $applications->fetch_assoc()): ?>
              <?php
                $appState = ApplicationStatus::application((string) $row['application_status']);
                $serviceState = ApplicationStatus::service((string) $row['status']);
                $submitted = $row['submitted_at'] ?: $row['start_date'];
                $failed = (int) $row['notification_failed'];
                $totalNotifications = (int) $row['notification_total'];
                $delivered = (int) $row['notification_delivered'];
              ?>
              <tr>
                <td>
                  <span class="sf-account-number"><?= htmlspecialchars((string) $row['account_number'], ENT_QUOTES, 'UTF-8') ?></span>
                  <span class="sf-table-secondary">ID #<?= (int) $row['account_id'] ?></span>
                </td>
                <td>
                  <span class="sf-table-primary"><?= htmlspecialchars((string) $row['full_name'], ENT_QUOTES, 'UTF-8') ?></span>
                  <span class="sf-table-secondary"><?= htmlspecialchars((string) $row['email'], ENT_QUOTES, 'UTF-8') ?></span>
                  <span class="sf-table-secondary"><?= htmlspecialchars((string) $row['contact_no'], ENT_QUOTES, 'UTF-8') ?></span>
                </td>
                <td>
                  <span class="sf-plan-chip"><?= htmlspecialchars((string) $row['service_name'], ENT_QUOTES, 'UTF-8') ?></span>
                  <span class="sf-table-secondary"><?= ApplicationStatus::money($row['monthly_rate']) ?> / month</span>
                </td>
                <td>
                  <span class="sf-table-primary"><?= htmlspecialchars(ApplicationStatus::date($submitted), ENT_QUOTES, 'UTF-8') ?></span>
                  <span class="sf-table-secondary"><?= $row['reviewed_at'] ? 'Reviewed ' . htmlspecialchars(ApplicationStatus::date($row['reviewed_at']), ENT_QUOTES, 'UTF-8') : 'Not yet reviewed' ?></span>
                </td>
                <td><span class="sf-status-chip <?= $appState['chip'] ?>"><span></span><?= htmlspecialchars($appState['label'], ENT_QUOTES, 'UTF-8') ?></span></td>
                <td><span class="sf-status-chip <?= $serviceState['chip'] ?>"><span></span><?= htmlspecialchars($serviceState['label'], ENT_QUOTES, 'UTF-8') ?></span></td>
                <td>
                  <?php if ($totalNotifications === 0): ?>
                    <span class="sf-table-secondary">Not queued</span>
                  <?php elseif ($failed > 0): ?>
                    <span class="sf-status-chip danger"><span></span><?= $failed ?> failed</span>
                    <span class="sf-table-secondary">Retry available</span>
                  <?php else: ?>
                    <span class="sf-status-chip <?= $delivered >= 2 ? 'success' : 'primary' ?>"><span></span><?= $delivered ?>/<?= $totalNotifications ?> recorded</span>
                    <span class="sf-table-secondary">Email + SMS ledger</span>
                  <?php endif; ?>
                </td>
                <td><a class="sf-row-action" href="/SPEEDFAST/modules/accounts/application_view.php?id=<?= (int) $row['account_id'] ?>">Review</a></td>
              </tr>
            <?php endwhile; ?>
            </tbody>
          </table>
        </div>

        <?php if ($totalPages > 1): ?>
          <nav class="sf-pagination" aria-label="Application pages">
            <?php if ($pageNumber > 1): ?>
              <a class="sf-page-link" href="<?= htmlspecialchars($filterUrl(['p' => $pageNumber - 1]), ENT_QUOTES, 'UTF-8') ?>">← Previous</a>
            <?php else: ?>
              <span class="sf-page-link is-disabled">← Previous</span>
            <?php endif; ?>
            <span class="sf-page-status">Page <?= $pageNumber ?> of <?= $totalPages ?></span>
            <?php if ($pageNumber < $totalPages): ?>
              <a class="sf-page-link" href="<?= htmlspecialchars($filterUrl(['p' => $pageNumber + 1]), ENT_QUOTES, 'UTF-8') ?>">Next →</a>
            <?php else: ?>
              <span class="sf-page-link is-disabled">Next →</span>
            <?php endif; ?>
          </nav>
        <?php endif; ?>
      <?php else: ?>
        <div class="sf-empty-state">
          <span aria-hidden="true"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
          <strong>No applications in this view</strong>
          <p><?= $search !== '' ? 'No application matched your search. Try a different name, email, phone number, or reference.' : 'New service requests will appear here as soon as they are submitted through the public application form.' ?></p>
          <a href="/SPEEDFAST/modules/accounts/applications.php" class="sf-btn sf-btn-secondary">View all applications</a>
        </div>
      <?php endif; ?>
    </section>
  </div>
</main>
<?php include __DIR__ . '/../../src/footer.php'; ?>
