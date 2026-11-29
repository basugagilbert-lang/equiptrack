<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php'; require_admin(); $title = 'Reports';
$from = $_GET['from'] ?? date('Y-m-01'); $to = $_GET['to'] ?? date('Y-m-d');
$p = [':f' => $from, ':t' => $to];
$s = $pdo->prepare("SELECT t.*, e.name AS eq, b.name AS bn, b.type FROM transactions t JOIN equipment e ON e.id=t.equipment_id
    JOIN borrowers b ON b.id=t.borrower_id WHERE t.date_borrowed BETWEEN :f AND :t ORDER BY t.date_borrowed DESC, t.id DESC");
$s->execute($p); $rows = $s->fetchAll();
$s = $pdo->prepare("SELECT e.name, e.category, SUM(t.qty) AS units, COUNT(*) AS times FROM transactions t JOIN equipment e ON e.id=t.equipment_id
    WHERE t.date_borrowed BETWEEN :f AND :t AND t.status IN ('Borrowed','Returned')
    GROUP BY e.id, e.name, e.category ORDER BY units DESC LIMIT 5");
$s->execute($p); $top = $s->fetchAll();
$problems = array_filter($rows, fn($r) => in_array($r['return_condition'], ['Damaged','Lost']));
$inv = $pdo->query('SELECT category, COUNT(*) AS types, SUM(total_qty) AS total, SUM(available_qty) AS avail FROM equipment GROUP BY category ORDER BY category')->fetchAll();
include $appRoot . '/includes/header.php'; ?>
<h2>Reports</h2>
<form class="search no-print" method="get">From <input type="date" name="from" value="<?= e($from) ?>"> To <input type="date" name="to" value="<?= e($to) ?>">
  <button class="btn">Generate</button> <button type="button" class="btn ghost" onclick="window.print()">Print report</button></form>
<p class="muted">Period: <?= e($from) ?> to <?= e($to) ?> &middot; <?= count($rows) ?> transactions</p>

<div class="cols">
<section><h3>Most borrowed equipment</h3>
<table><tr><th>Equipment</th><th>Category</th><th>Units</th><th>Times</th></tr>
<?php foreach ($top as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['category']) ?></td><td><?= $r['units'] ?></td><td><?= $r['times'] ?></td></tr>
<?php endforeach; if (!$top): ?><tr><td colspan="4" class="muted">No activity in this period.</td></tr><?php endif; ?></table></section>
<section><h3>Inventory by category</h3>
<table><tr><th>Category</th><th>Types</th><th>Total</th><th>Available</th></tr>
<?php foreach ($inv as $r): ?><tr><td><?= e($r['category']) ?></td><td><?= $r['types'] ?></td><td><?= $r['total'] ?></td><td><?= $r['avail'] ?></td></tr><?php endforeach; ?></table></section>
</div>

<section><h3>Damaged or lost on return</h3>
<table><tr><th>Equipment</th><th>Borrower</th><th>Qty</th><th>Returned</th><th>Condition</th></tr>
<?php foreach ($problems as $r): ?><tr class="borrow-row"><td><a class="borrow-detail-link" href="borrowed_detail.php?id=<?= (int)$r['id'] ?>&amp;from=reports.php"><?= e($r['eq']) ?></a></td><td><?= e($r['bn']) ?></td><td><?= $r['qty'] ?></td><td><?= e($r['date_returned']) ?></td><td><span class="tag red"><?= e($r['return_condition']) ?></span></td></tr>
<?php endforeach; if (!$problems): ?><tr><td colspan="5" class="muted">No damaged or lost items in this period.</td></tr><?php endif; ?></table></section>

<section><h3>All transactions</h3>
<table><tr><th>#</th><th>Equipment</th><th>Borrower</th><th>Type</th><th>Qty</th><th>Requested</th><th>Borrowed</th><th>Due</th><th>Returned</th><th>Status</th></tr>
<?php foreach ($rows as $r): ?><tr class="borrow-row"><td><?= $r['id'] ?></td><td><a class="borrow-detail-link" href="borrowed_detail.php?id=<?= (int)$r['id'] ?>&amp;from=reports.php"><?= e($r['eq']) ?></a></td><td><?= e($r['bn']) ?></td><td><?= e($r['type']) ?></td><td><?= $r['qty'] ?></td>
<td><?= e($r['requested_at'] ?: '-') ?></td><td><?= e(in_array($r['status'], ['Pending','Rejected'], true) ? '-' : $r['date_borrowed']) ?></td><td><?= e($r['due_date']) ?></td><td><?= e($r['date_returned'] ?: '-') ?></td><td><?= e($r['status']) ?><?= $r['return_condition'] ? ' (' . e($r['return_condition']) . ')' : '' ?><?= $r['status']==='Rejected' && $r['rejection_reason'] ? '<br><small>' . e($r['rejection_reason']) . '</small>' : '' ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="10" class="muted">No transactions in this period.</td></tr><?php endif; ?></table></section>
<?php include $appRoot . '/includes/footer.php';
