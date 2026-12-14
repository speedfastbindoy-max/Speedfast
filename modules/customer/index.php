<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../config/helpers.php';
if (!is_logged_in()) {
    redirect(base_url() . 'index.php?page=signin');
}
if (!is_admin()) {
    http_response_code(403);
    exit('Admin access required.');
}
require_once __DIR__ . '/../../config/db.php';
$search = query_string('search');
$limit = 10; $page = max(1, (int) query_string('page', '1')); $offset = ($page - 1) * $limit;
$where = "WHERE status = 'active'"; $params = []; $types = '';
if ($search !== '') { $where .= " AND (full_name LIKE ? OR email LIKE ? OR contact_no LIKE ?)"; $like = "%$search%"; $params = [$like, $like, $like]; $types = 'sss'; }
$countStmt = $conn->prepare("SELECT COUNT(*) FROM customers $where");
if ($params) $countStmt->bind_param($types, ...$params);
$countStmt->execute(); $countStmt->bind_result($totalRows); $countStmt->fetch(); $countStmt->close();
$totalPages = max(1, (int)ceil($totalRows / $limit));
$queryParams = $params; $queryTypes = $types . 'ii'; $queryParams[] = $limit; $queryParams[] = $offset;
$stmt = $conn->prepare("SELECT customer_id, full_name, contact_no, email, date_created, status FROM customers $where ORDER BY date_created DESC LIMIT ? OFFSET ?");
$stmt->bind_param($queryTypes, ...$queryParams); $stmt->execute(); $result = $stmt->get_result();
$page_title = 'Customers';
include __DIR__ . '/../../src/header.php';
?>
<main class="sf-page sf-customers-page" id="main-content"><div class="sf-page-inner">
  <section class="sf-page-heading"><div><span class="sf-eyebrow">Subscriber directory</span><h1>Customers</h1><p>Manage customer profiles while preserving account and transaction history.</p></div><div class="sf-heading-stat"><strong><?= number_format((int)$totalRows) ?></strong><span>active customers</span></div></section>
  <section class="sf-panel sf-customers-panel">
    <form method="GET" action="/SPEEDFAST/modules/customer/index.php" class="sf-customer-search-form" role="search"><label class="sf-search-field"><span aria-hidden="true">⌕</span><input type="search" name="search" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Search name, email, or contact number…" aria-label="Search customers"></label><button class="sf-btn sf-btn-primary" type="submit">Search</button><?php if ($search !== ''): ?><a class="sf-btn sf-btn-secondary" href="/SPEEDFAST/modules/customer/index.php">Clear</a><?php endif; ?></form>
    <div class="sf-panel-heading sf-customers-table-heading"><div><h2>Customer records</h2><p><?= $search !== '' ? 'Search results for "' . htmlspecialchars($search, ENT_QUOTES, 'UTF-8') . '"' : 'Latest active customer records' ?></p></div><span class="sf-record-count"><?= number_format((int)$totalRows) ?> results</span></div>
    <div class="sf-table-scroll"><table class="sf-data-table"><caption class="sr-only">Active customer records</caption><thead><tr><th>Customer</th><th>Contact number</th><th>Email address</th><th>Date added</th><th>Actions</th></tr></thead><tbody>
      <?php if ($result->num_rows > 0): while ($row = $result->fetch_assoc()): $initial = strtoupper(substr(trim($row['full_name'] ?? 'C'), 0, 1)); ?>
      <tr><td><div class="sf-customer-cell"><span class="sf-avatar sf-avatar-small"><?= htmlspecialchars($initial) ?></span><span><strong class="sf-table-primary"><?= htmlspecialchars($row['full_name']) ?></strong><small class="sf-table-secondary">Customer #<?= str_pad((string)$row['customer_id'], 4, '0', STR_PAD_LEFT) ?></small></span></div></td><td><?= htmlspecialchars($row['contact_no'] ?? '—') ?></td><td><?= htmlspecialchars($row['email'] ?? '—') ?></td><td><?= $row['date_created'] ? date('M d, Y', strtotime($row['date_created'])) : '—' ?></td><td>
      <div class="sf-table-actions">
        <a href="/SPEEDFAST/modules/customer/billing_history.php?customer_id=<?= (int)$row['customer_id'] ?>" class="sf-row-action" aria-label="View billing history for <?= htmlspecialchars($row['full_name']) ?>">Billing history</a>
        <form method="POST" action="/SPEEDFAST/modules/customer/delete.php" onsubmit="return confirmDeactivate(event,this)" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['customer_id'] ?>"><input type="hidden" name="search" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="page" value="<?= $page ?>"><button class="sf-row-action danger" type="submit" aria-label="Deactivate <?= htmlspecialchars($row['full_name']) ?>">Deactivate</button></form>
      </div>
      </td></tr>
      <?php endwhile; else: ?><tr><td colspan="5"><div class="sf-empty-state"><span>⌕</span><strong>No customers found</strong><p>Try a different name, email address, or contact number.</p></div></td></tr><?php endif; ?>
    </tbody></table></div>
    <?php $from = $totalRows === 0 ? 0 : $offset + 1; $to = min($offset + $limit, $totalRows); $baseUrl = '/SPEEDFAST/modules/customer/index.php?search=' . urlencode($search) . '&page='; ?>
    <div class="sf-table-footer"><span>Showing <strong><?= $from ?>–<?= $to ?></strong> of <strong><?= number_format((int)$totalRows) ?></strong> customers</span><div class="sf-pagination"><a href="<?= $baseUrl . max(1, $page - 1) ?>" class="<?= $page <= 1 ? 'is-disabled' : '' ?>" aria-label="Previous page">← Previous</a><span>Page <?= $page ?> of <?= $totalPages ?></span><a href="<?= $baseUrl . min($totalPages, $page + 1) ?>" class="<?= $page >= $totalPages ? 'is-disabled' : '' ?>" aria-label="Next page">Next →</a></div></div>
  </section>
</div></main>
<script>
function confirmDeactivate(event, form){event.preventDefault();if(window.Swal){Swal.fire({title:'Deactivate this customer?',text:'The customer will be marked inactive. Financial and transaction history will be retained.',icon:'warning',showCancelButton:true,confirmButtonText:'Deactivate customer',cancelButtonText:'Keep customer',confirmButtonColor:'#d9485f'}).then(result=>{if(result.isConfirmed)form.submit();});}else if(window.confirm('Deactivate this customer? Their financial history will be retained.')){form.submit();}return false;}
<?php if (isset($_SESSION['success'])): ?>Swal.fire({title:'Customer updated',text:<?= json_encode($_SESSION['success'], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>,icon:'success',confirmButtonColor:'#2867ee'});<?php unset($_SESSION['success']); endif; ?>
<?php if (isset($_SESSION['error'])): ?>Swal.fire({title:'Unable to update customer',text:<?= json_encode($_SESSION['error'], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>,icon:'error',confirmButtonColor:'#2867ee'});<?php unset($_SESSION['error']); endif; ?>
</script>
<?php $stmt->close(); $conn->close(); include __DIR__ . '/../../src/footer.php'; ?>