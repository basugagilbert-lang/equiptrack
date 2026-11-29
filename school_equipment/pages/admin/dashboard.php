<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php'; require_admin(); $title = 'Dashboard';
$q = fn($sql) => $pdo->query($sql)->fetchColumn();
$stats = [
  'Equipment types' => $q('SELECT COUNT(*) FROM equipment'),
  'Units available' => $q('SELECT COALESCE(SUM(available_qty),0) FROM equipment'),
  'Units out now'   => $q("SELECT COALESCE(SUM(qty),0) FROM transactions WHERE status='Borrowed'"),
  'Overdue'         => $q("SELECT COUNT(*) FROM transactions WHERE status='Borrowed' AND due_date < CURDATE()"),
  'Borrowers'       => $q('SELECT COUNT(*) FROM borrowers'),
];
$pendingApprovals = (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE status='Pending'")->fetchColumn();
$sql = "SELECT t.*, e.name AS eq, e.code, b.name AS bn, b.type FROM transactions t
        JOIN equipment e ON e.id=t.equipment_id JOIN borrowers b ON b.id=t.borrower_id ";
$overdue = $pdo->query($sql . "WHERE t.status='Borrowed' AND t.due_date < CURDATE() ORDER BY t.due_date LIMIT 10")->fetchAll();
$recent  = $pdo->query($sql . "ORDER BY t.id DESC LIMIT 8")->fetchAll();
$low = $pdo->query('SELECT * FROM equipment WHERE available_qty = 0 ORDER BY name')->fetchAll();
include $appRoot . '/includes/header.php'; ?>
<h2>Dashboard</h2>
<div class="alert warnbar">Use a unique password and keep your recovery email up to date from your account profile.</div>
<div class="stats">
<?php foreach ($stats as $k => $v): ?>
  <div class="stat <?= $k==='Overdue' && $v>0 ? 'warn' : '' ?>"><b><?= $v ?></b><span><?= $k ?></span></div>
<?php endforeach; ?>
  <div class="stat"><b><a href="approvals.php"><?= $pendingApprovals ?></a></b><span>Pending approvals</span></div>
</div>

<div class="cols">
<section><h3>Overdue items</h3>
<?php if (!$overdue): ?><p class="muted">Nothing is overdue. Every borrowed item is within its due date.</p><?php else: ?>
<table><tr><th>Equipment</th><th>Borrower</th><th>Qty</th><th>Was due</th><th>Days late</th></tr>
<?php foreach ($overdue as $r): ?><tr class="borrow-row">
  <td><a class="borrow-detail-link" href="borrowed_detail.php?id=<?= (int)$r['id'] ?>&amp;from=dashboard.php"><?= e($r['eq']) ?></a></td><td><?= e($r['bn']) ?></td><td><?= $r['qty'] ?></td><td><?= $r['due_date'] ?></td>
  <td><span class="tag red"><?= (new DateTime())->diff(new DateTime($r['due_date']))->days ?></span></td></tr>
<?php endforeach; ?></table><?php endif; ?></section>

<section><h3>Fully out of stock</h3>
<?php if (!$low): ?><p class="muted">Every equipment type has at least one unit available.</p><?php else: ?>
<table><tr><th>Code</th><th>Equipment</th></tr>
<?php foreach ($low as $r): ?><tr><td><?= e($r['code']) ?></td><td><?= e($r['name']) ?></td></tr><?php endforeach; ?></table><?php endif; ?></section>
</div>

<section><h3>Recent activity</h3>
<table><tr><th>#</th><th>Equipment</th><th>Borrower</th><th>Qty</th><th>Requested / Borrowed</th><th>Due</th><th>Status</th></tr>
<?php foreach ($recent as $r):
  $late = $r['status']==='Borrowed' && $r['due_date']<date('Y-m-d');
  $statusLabel = $r['status']==='Pending' ? 'Pending' : ($r['status']==='Rejected' ? 'Rejected' : ($r['status']==='Returned' ? 'Returned' : ($late ? 'Overdue' : 'Approved / Borrowed')));
  $statusClass = $r['status']==='Rejected' || $late ? 'red' : ($r['status']==='Pending' ? 'amber' : 'green');
  $displayDate = in_array($r['status'], ['Pending','Rejected'], true) ? ($r['requested_at'] ?: $r['date_borrowed']) : $r['date_borrowed'];
?><tr class="borrow-row"><td><?= (int)$r['id'] ?></td><td><a class="borrow-detail-link" href="borrowed_detail.php?id=<?= (int)$r['id'] ?>&amp;from=dashboard.php"><?= e($r['eq']) ?></a></td><td><?= e($r['bn']) ?></td><td><?= (int)$r['qty'] ?></td>
<td><?= e($displayDate) ?></td><td><?= e($r['due_date']) ?></td>
<td><span class="tag <?= e($statusClass) ?>"><?= e($statusLabel) ?></span></td></tr>
<?php endforeach; if (!$recent): ?><tr><td colspan="7" class="muted">No transactions yet. Use Issue Equipment to record the first one.</td></tr><?php endif; ?></table></section>
<?php include $appRoot . '/includes/footer.php';
