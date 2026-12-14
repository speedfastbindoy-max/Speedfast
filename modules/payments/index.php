<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: /SPEEDFAST/index.php?page=signin");
    exit();
}
if (!in_array($_SESSION['role'] ?? '', ['Admin', 'Cashier'], true)) {
    http_response_code(403);
    exit('You do not have permission to view this page.');
}

require_once __DIR__ . '/../../config/db.php';

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$method = isset($_GET['method']) ? trim($_GET['method']) : '';
$date   = isset($_GET['date']) ? trim($_GET['date']) : '';

$where_clauses = [];
$params = [];
$types = '';

if ($search !== '') {
    $where_clauses[] = "(c.full_name LIKE ? OR pr.receipt_number LIKE ? OR a.account_number LIKE ?)";
    $search_wildcard = "%$search%";
    $params[] = $search_wildcard;
    $params[] = $search_wildcard;
    $params[] = $search_wildcard;
    $types .= 'sss';
}

if ($method !== '') {
    $where_clauses[] = "p.payment_method = ?";
    $params[] = $method;
    $types .= 's';
}

if ($date !== '') {
    $where_clauses[] = "DATE(p.payment_date) = ?";
    $params[] = $date;
    $types .= 's';
}

$where_sql = count($where_clauses) > 0 ? "WHERE " . implode(" AND ", $where_clauses) : "";

$metrics_query = "
    SELECT
        IFNULL(SUM(p.amount_paid), 0) AS total_collected,
        COUNT(CASE WHEN DATE(p.payment_date) = CURDATE() THEN 1 END) AS transactions_today,
        IFNULL(SUM(CASE WHEN DATE_FORMAT(p.payment_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m') THEN p.amount_paid END), 0) AS this_month
    FROM payments p
";
$metrics_res = $conn->query($metrics_query)->fetch_assoc();

$query = "
    SELECT
        p.payment_id,
        p.amount_paid,
        p.payment_method,
        p.payment_date,
        b.bill_id,
        a.account_number,
        c.full_name AS customer_name,
        u.full_name AS cashier_name,
        pr.receipt_number
    FROM payments p
    JOIN bills b ON p.bill_id = b.bill_id
    JOIN accounts a ON b.account_id = a.account_id
    JOIN customers c ON a.customer_id = c.customer_id
    LEFT JOIN users u ON p.processed_by = u.user_id
    LEFT JOIN payment_receipts pr ON p.payment_id = pr.payment_id
    $where_sql
    ORDER BY p.payment_date DESC
";

$stmt = $conn->prepare($query);
if (count($params) > 0) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$payments = $stmt->get_result();
$total_rows = $payments->num_rows;

$page_title = 'Payment History | RaySirPay';
$page_description = 'Review recorded payment transactions for SpeedFast subscribers.';
$page_robots = 'noindex,nofollow';
$needs_sweetalert = false;

include __DIR__ . '/../../src/header.php';
?>

<main class="sf-page" id="main-content">
    <div class="sf-page-inner">
        <div class="max-w-7xl mx-auto px-6 py-8">

            <section class="sf-section">
                <div class="sf-section-header flex flex-col-reverse flex-row-reverse md:flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
                    <div>
                        <h2 class="sf-section-title text-3xl font-black text-slate-800 tracking-tight">Payment History</h2>
                        <p class="sf-section-subtext text-slate-500 text-sm">All recorded payment transactions</p>
                    </div>
                    <div class="flex gap-2">
                        <a href="/SPEEDFAST/modules/reports/index.php" class="sf-btn sf-btn-ghost text-sm font-semibold hover:text-slate-600 transition-colors">
                            ← Back to Reports
                        </a>
                        <button onclick="window.print()" class="sf-btn sf-btn-secondary text-sm font-semibold hover:bg-slate-100 transition-colors shadow">
                            🖨 Print
                        </button>
                    </div>
                </div>

                <form method="GET" class="sf-form mb-6">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search by customer, reference no..." class="sf-input sf-input-bordered flex-1">
                        <select name="method" class="sf-select sf-select-bordered px-4 py-2 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-primary">
                            <option value="">All Methods</option>
                            <?php
                            $methods = ['Cash', 'Bank Transfer', 'GCash QR Ph', 'Maya QR Ph', 'GCash', 'Maya', 'Cheque'];
                            foreach ($methods as $m): ?>
                                <option value="<?= $m ?>" <?= $method === $m ? 'selected' : '' ?>><?= $m ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="date" name="date" value="<?= htmlspecialchars($date) ?>"
                               class="sf-input sf-input-bordered px-4 py-2 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-primary">
                        <button type="submit" class="sf-btn sf-btn-primary">Filter</button>
                        <?php if ($search !== '' || $method !== '' || $date !== ''): ?>
                            <a href="?" class="sf-btn sf-btn-ghost text-sm">Clear</a>
                        <?php endif; ?>
                    </div>
                </form>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                    <div class="bg-white rounded-xl p-5 shadow border border-slate-100">
                        <p class="text-slate-500 text-xs uppercase tracking-wider mb-2">Total Collected</p>
                        <p class="text-3xl font-bold text-slate-800">₱<?= number_format($metrics_res['total_collected'], 2) ?></p>
                    </div>
                    <div class="bg-white rounded-xl p-5 shadow border border-slate-100">
                        <p class="text-slate-500 text-xs uppercase tracking-wider mb-2">Transactions Today</p>
                        <p class="text-3xl font-bold text-blue-600">><?= number_format($metrics_res['transactions_today']) ?></p>
                    </div>
                    <div class="bg-white rounded-xl p-5 shadow border border-slate-100">
                        <p class="text-slate-500 text-xs uppercase tracking-wider mb-2">This Month</p>
                        <p class="text-3xl font-bold text-green-600">₱<?= number_format($metrics_res['this_month'], 2) ?></p>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow overflow-hidden">
                    <div class="px-6 py-4 border-b bg-slate-50">
                        <h3 class="font-semibold text-slate-700">Payment Records</h3>
                    </div>
                    <table class="w-full text-sm text-slate-600">
                        <thead class="text-slate-500 border-b">
                            <tr class="text-left text-slate-500 border-b">
                                <th class="px-6 py-4">Payment ID</th>
                                <th class="px-6 py-4">Customer</th>
                                <th class="px-6 py-4">Account #</th>
                                <th class="px-6 py-4">Bill ID</th>
                                <th class="px-6 py-4">Amount Paid</th>
                                <th class="px-6 py-4">Method</th>
                                <th class="px-6 py-4">Reference No.</th>
                                <th class="px-6 py-4">Date</th>
                                <th class="px-6 py-4">Processed By</th>
                                <th class="px-6 py-4">Receipt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($total_rows > 0): ?>
                                <?php while ($row = $payments->fetch_assoc()): ?>
                                    <tr class="border-b hover:bg-slate-50">
                                        <td class="px-6 py-4 text-slate-400 font-mono">#<?= sprintf("%04d", $row['payment_id']) ?></td>
                                        <td class="px-6 py-4 font-semibold text-slate-800"><?= htmlspecialchars($row['customer_name']) ?></td>
                                        <td class="px-6 py-4 font-mono text-xs text-slate-500"><?= htmlspecialchars($row['account_number']) ?></td>
                                        <td class="px-6 py-4">#<?= sprintf("%04d", $row['bill_id']) ?></td>
                                        <td class="px-6 py-4 font-semibold text-green-600">₱<?= number_format($row['amount_paid'], 2) ?></td>
                                        <td class="px-6 py-4">
                                            <?php
                                            $method_badge = match($row['payment_method']) {
                                                'GCash', 'GCash QR Ph' => 'primary',
                                                'Maya', 'Maya QR Ph' => 'success',
                                                'Cash' => 'warning',
                                                default => 'secondary'
                                            };
                                            ?>
                                            <span class="sf-status-chip <?= $method_badge ?>">
                                                <span></span><?= htmlspecialchars($row['payment_method']) ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-slate-500 font-mono text-xs"><?= htmlspecialchars($row['receipt_number'] ?? 'N/A') ?></td>
                                        <td class="px-6 py-4 text-slate-500"><?= date('Y-m-d h:i A', strtotime($row['payment_date'])) ?></td>
                                        <td class="px-6 py-4 text-slate-700"><?= htmlspecialchars($row['cashier_name'] ?? 'Former User') ?></td>
                                        <td class="px-6 py-4">
                                            <?php if (!empty($row['receipt_number'])): ?>
                                                <a href="/SPEEDFAST/modules/billing/receipt.php?receipt_no=<?= urlencode($row['receipt_number']) ?>" class="text-primary hover:underline text-xs font-semibold">View/Print</a>
                                            <?php else: ?>
                                                <span class="text-slate-400 text-xs italic">No Receipt</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="10" class="text-center text-slate-400 py-10">No payments recorded matching the filter criteria.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    <div class="px-6 py-4 border-t bg-slate-50 text-sm text-slate-500">
                        Total Records: <strong><?= $total_rows ?></strong>
                    </div>
                </div>

            </section>

        </div>
    </div>
</main>

<?php include __DIR__ . '/../../src/footer.php'; ?>