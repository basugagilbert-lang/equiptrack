<?php
require_once __DIR__ . '/../includes/borrower_auth.php';
$title = 'My Dashboard';
$type = $borrowerType;
$id = (int)$borrowerUserId;
$rules = get_rules($type);
$profile = get_borrower($type, $id);
if (!$profile) {
    http_response_code(404);
    exit('Borrower profile not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    $transactionId = isset($_POST['transaction_id']) ? filter_var($_POST['transaction_id'], FILTER_VALIDATE_INT) : false;
    if ($action !== 'cancel' || $transactionId === false || $transactionId < 1) {
        flash('Choose a valid pending request.', 'err');
    } else {
        $cancel = $pdo->prepare(
            "UPDATE transactions SET status='Cancelled', rejection_reason='Cancelled by borrower'
             WHERE id=? AND borrower_type=? AND borrower_id=? AND status='Pending'"
        );
        $cancel->execute([(int)$transactionId, $type, $id]);
        flash($cancel->rowCount() === 1 ? 'Pending request cancelled.' : 'That request cannot be cancelled.', $cancel->rowCount() === 1 ? 'ok' : 'err');
    }
    redirect('dashboard.php');
}

$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$category = isset($_GET['category']) && is_string($_GET['category']) ? trim($_GET['category']) : '';
$categories = $pdo->query('SELECT DISTINCT category FROM equipment ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
$catalogSql = 'SELECT id, code, name, category, location, total_qty, available_qty FROM equipment WHERE (name LIKE ? OR code LIKE ? OR category LIKE ?)';
$catalogParams = ['%' . $search . '%', '%' . $search . '%', '%' . $search . '%'];
if ($category !== '') {
    $catalogSql .= ' AND category=?';
    $catalogParams[] = $category;
}
$catalogSql .= ' ORDER BY category, name';
$catalogQuery = $pdo->prepare($catalogSql);
$catalogQuery->execute($catalogParams);
$catalog = $catalogQuery->fetchAll();

$historyQuery = $pdo->prepare(
    "SELECT t.*, e.name AS equipment_name, e.code, e.category
     FROM transactions t JOIN equipment e ON e.id=t.equipment_id
     WHERE t.borrower_type=? AND t.borrower_id=?
     ORDER BY t.id DESC"
);
$historyQuery->execute([$type, $id]);
$allTransactions = $historyQuery->fetchAll();
$active = array_values(array_filter($allTransactions, static function ($row) { return $row['status'] === 'Borrowed'; }));
$pending = array_values(array_filter($allTransactions, static function ($row) { return $row['status'] === 'Pending'; }));
$history = array_values(array_filter($allTransactions, static function ($row) { return in_array($row['status'], ['Returned', 'Rejected', 'Cancelled'], true); }));
$overdueCount = count(array_filter($active, static function ($row) { return $row['due_date'] < date('Y-m-d'); }));
$blockedForOverdue = $overdueCount > 0;
include __DIR__ . '/../includes/borrower_header.php';
?>
<h2>Welcome, <?= e($profile['full_name']) ?></h2>
<div class="stats">
  <div class="stat"><b><?= count($active) ?></b><span>Active borrows</span></div>
  <div class="stat <?= $overdueCount ? 'warn' : '' ?>"><b><?= $overdueCount ?></b><span>Overdue items</span></div>
  <div class="stat"><b><?= count($pending) ?></b><span>Pending requests</span></div>
</div>
<?php if ($blockedForOverdue): ?><div class="alert err">You have overdue equipment. New requests are blocked until overdue items are returned.</div><?php endif; ?>
<p class="muted">Request limit: <?= (int)$rules['max_items_per_request'] ?> item(s) per request; maximum borrow period: <?= (int)$rules['max_borrow_days'] ?> days.</p>

<section id="available-equipment">
  <h3>Available equipment</h3>
  <form method="get" class="search">
    <input name="q" placeholder="Search equipment" value="<?= e($search) ?>">
    <select name="category"><option value="">All categories</option><?php foreach ($categories as $option): ?>
      <option value="<?= e($option) ?>" <?= $category === $option ? 'selected' : '' ?>><?= e($option) ?></option>
    <?php endforeach; ?></select>
    <button class="btn">Filter</button>
  </form>
  <div class="admin-table-wrap"><table>
    <tr><th>Code</th><th>Equipment</th><th>Category</th><th>Location</th><th>Available</th><th>Request</th></tr>
    <?php foreach ($catalog as $item): ?><tr>
      <td><?= e($item['code']) ?></td><td><?= e($item['name']) ?></td><td><?= e($item['category']) ?></td>
      <td><?= e($item['location'] ?? '-') ?></td><td><?= (int)$item['available_qty'] ?> / <?= (int)$item['total_qty'] ?></td>
      <td><?php if ((int)$item['available_qty'] > 0 && !$blockedForOverdue): ?>
        <a class="btn sm" href="request.php?equipment_id=<?= (int)$item['id'] ?>">Request</a>
      <?php elseif ($blockedForOverdue): ?><span class="tag red">Overdue items</span>
      <?php else: ?><span class="tag grey">Unavailable</span><?php endif; ?></td>
    </tr><?php endforeach; if (!$catalog): ?><tr><td colspan="6" class="muted">No equipment matches your search.</td></tr><?php endif; ?>
  </table></div>
</section>

<section>
  <h3>My active borrows</h3>
  <div class="admin-table-wrap"><table><tr><th>Equipment</th><th>Qty</th><th>Borrowed</th><th>Due</th><th>Status</th></tr>
    <?php foreach ($active as $row): $late = $row['due_date'] < date('Y-m-d'); ?><tr>
      <td><a href="../borrowed_detail.php?id=<?= (int)$row['id'] ?>&amp;from=borrower/dashboard.php"><?= e($row['equipment_name']) ?></a></td>
      <td><?= (int)$row['qty'] ?></td><td><?= e($row['date_borrowed']) ?></td><td><?= e($row['due_date']) ?></td>
      <td><span class="tag <?= $late ? 'red' : 'green' ?>"><?= $late ? 'Overdue' : 'Borrowed' ?></span></td>
    </tr><?php endforeach; if (!$active): ?><tr><td colspan="5" class="muted">No active borrows.</td></tr><?php endif; ?>
  </table></div>
</section>

<section id="pending-requests">
  <h3>My pending requests</h3>
  <div class="admin-table-wrap"><table><tr><th>Equipment</th><th>Qty</th><th>Date needed</th><th>Due</th><th>Purpose</th><th>Action</th></tr>
    <?php foreach ($pending as $row): ?><tr>
      <td><?= e($row['equipment_name']) ?></td><td><?= (int)$row['qty'] ?></td>
      <td><?= e($row['date_needed'] ?: '-') ?><?= $row['time_needed'] ? ' ' . e(substr($row['time_needed'], 0, 5)) : '' ?></td>
      <td><?= e($row['due_date']) ?></td><td><?= e($row['purpose'] ?: $row['remarks'] ?: '-') ?></td>
      <td><form method="post" onsubmit="return confirm('Cancel this pending request?')">
        <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="transaction_id" value="<?= (int)$row['id'] ?>">
        <button class="btn sm ghost">Cancel request</button>
      </form></td>
    </tr><?php endforeach; if (!$pending): ?><tr><td colspan="6" class="muted">No pending requests.</td></tr><?php endif; ?>
  </table></div>
</section>

<section>
  <h3>My history</h3>
  <div class="admin-table-wrap"><table><tr><th>Equipment</th><th>Qty</th><th>Borrowed</th><th>Due</th><th>Returned</th><th>Status</th></tr>
    <?php foreach ($history as $row):
        $statusLabel = $row['status'] === 'Cancelled' ? 'Cancelled' : ($row['status'] === 'Rejected' ? 'Rejected' : 'Returned');
        $statusClass = in_array($row['status'], ['Rejected', 'Cancelled'], true) ? 'red' : 'green';
    ?><tr>
      <td><a href="../borrowed_detail.php?id=<?= (int)$row['id'] ?>&amp;from=borrower/dashboard.php"><?= e($row['equipment_name']) ?></a></td>
      <td><?= (int)$row['qty'] ?></td><td><?= e($row['date_borrowed']) ?></td><td><?= e($row['due_date']) ?></td>
      <td><?= e($row['date_returned'] ?: '-') ?></td><td><span class="tag <?= $statusClass ?>"><?= e($statusLabel) ?></span></td>
    </tr><?php endforeach; if (!$history): ?><tr><td colspan="6" class="muted">No completed or cancelled requests.</td></tr><?php endif; ?>
  </table></div>
</section>
<?php include __DIR__ . '/../includes/borrower_footer.php'; ?>
