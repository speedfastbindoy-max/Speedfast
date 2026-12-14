<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../config/helpers.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: /SPEEDFAST/index.php?page=signin");
    exit();
}
if (!in_array($_SESSION['role'] ?? '', ['Admin'], true)) {
    http_response_code(403);
    exit('You do not have permission to view this page.');
}

require_once __DIR__ . '/../../config/db.php';

$search_user = query_string('user');
$filter_action = query_string('action_type');

$where_clauses = [];
$params = [];
$types = '';

if ($search_user !== '') {
    $where_clauses[] = "u.full_name LIKE ?";
    $search_wildcard = "%$search_user%";
    $params[] = $search_wildcard;
    $types .= 's';
}

if ($filter_action !== '') {
    $where_clauses[] = "log.action = ?";
    $params[] = $filter_action;
    $types .= 's';
}

$where_sql = count($where_clauses) > 0 ? "WHERE " . implode(" AND ", $where_clauses) : "";

$query = "
    SELECT
        log.log_id,
        log.action,
        log.details,
        log.log_time,
        u.full_name AS operator_name
    FROM audit_log log
    JOIN users u ON log.user_id = u.user_id
    $where_sql
    ORDER BY log.log_time DESC
";

$stmt = $conn->prepare($query);
if (count($params) > 0) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$logs = $stmt->get_result();
$total_rows = $logs->num_rows;

$page_title = 'System Audit Trail';
include __DIR__ . '/../../src/header.php';
?>

<main class="sf-page" id="main-content">
    <div class="sf-page-inner">
        <div class="max-w-7xl mx-auto px-6 py-8">

            <section class="sf-section">
                <div class="sf-section-header flex flex-col-reverse flex-row-reverse md:flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
                    <div>
                        <h2 class="sf-section-title text-3xl font-black text-slate-800 tracking-tight">System Audit Trail</h2>
                        <p class="sf-section-subtext text-slate-500 text-sm">Security logging, authorization events, and tracking modifications</p>
                    </div>
                    <div class="flex gap-2">
                        <a href="/SPEEDFAST/modules/reports/index.php" class="sf-btn sf-btn-ghost text-sm font-semibold hover:text-slate-600 transition-colors">
                            ← Back to Reports
                        </a>
                        <button onclick="window.print()" class="sf-btn sf-btn-secondary text-sm font-semibold hover:bg-slate-100 transition-colors shadow">
                            🖨 Print Trail
                        </button>
                    </div>
                </div>

                <form method="GET" class="sf-form mb-6">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <input type="text" name="user" value="<?= htmlspecialchars($search_user) ?>" placeholder="Search by personnel name..." class="sf-input sf-input-bordered flex-1">
                        <select name="action_type" class="sf-select sf-select-bordered px-4 py-2 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-primary">
                            <option value="">All Actions</option>
                            <option value="APPROVE" <?= $filter_action === 'APPROVE' ? 'selected' : '' ?>>Approvals</option>
                            <option value="REJECT" <?= $filter_action === 'REJECT' ? 'selected' : '' ?>>Rejections</option>
                            <option value="PAYMENT" <?= $filter_action === 'PAYMENT' ? 'selected' : '' ?>>Payments Collected</option>
                            <option value="DELETE" <?= $filter_action === 'DELETE' ? 'selected' : '' ?>>Deletions</option>
                            <option value="CUSTOMER_STATUS" <?= $filter_action === 'CUSTOMER_STATUS' ? 'selected' : '' ?>>Customer Status Changes</option>
                        </select>
                        <button type="submit" class="sf-btn sf-btn-primary">Filter</button>
                        <?php if ($search_user !== '' || $filter_action !== ''): ?>
                            <a href="?" class="sf-btn sf-btn-ghost text-sm">Clear</a>
                        <?php endif; ?>
                    </div>
                </form>

                <div class="bg-white rounded-xl shadow overflow-hidden">
                    <div class="px-6 py-4 border-b bg-slate-50">
                        <h3 class="font-semibold text-slate-700">Audit Log Entries</h3>
                    </div>
                    <table class="w-full text-sm text-slate-600">
                        <thead class="text-slate-500 border-b">
                            <tr class="text-left text-slate-500 border-b">
                                <th class="px-6 py-4">Log ID</th>
                                <th class="px-6 py-4">Timestamp</th>
                                <th class="px-6 py-4">Personnel</th>
                                <th class="px-6 py-4">Action Flag</th>
                                <th class="px-6 py-4">Activity Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($total_rows > 0): ?>
                                <?php while ($row = $logs->fetch_assoc()): ?>
                                    <tr class="border-b hover:bg-slate-50">
                                        <td class="px-6 py-4 font-semibold text-slate-800">#<?= $row['log_id'] ?></td>
                                        <td class="px-6 py-4 text-slate-500 whitespace-nowrap"><?= date('Y-m-d g:i A', strtotime($row['log_time'])) ?></td>
                                        <td class="px-6 py-4 font-semibold text-slate-800"><?= htmlspecialchars($row['operator_name'] ?? 'Former user') ?></td>
                                        <td class="px-6 py-4">
                                            <?php
                                            $badge = match($row['action']) {
                                                'APPROVE' => 'success',
                                                'REJECT', 'DELETE' => 'danger',
                                                'PAYMENT' => 'primary',
                                                default => 'secondary'
                                            };
                                            ?>
                                            <span class="sf-status-chip <?= $badge ?>">
                                                <span></span><?= htmlspecialchars($row['action']) ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-slate-700 max-w-md break-words"><?= htmlspecialchars($row['details']) ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center text-slate-400 py-10">No logged events found matching specified parameters.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    <div class="px-6 py-4 border-t bg-slate-50 text-sm text-slate-500">
                        Total Audited Items: <strong><?= $total_rows ?></strong>
                    </div>
                </div>

            </section>

        </div>
    </div>
</main>

<?php include __DIR__ . '/../../src/footer.php'; ?>
