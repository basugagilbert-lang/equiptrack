<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php'; require_student(); $title = 'My Items';
$bid = (int)($_SESSION['bid'] ?? 0);
$s = $pdo->prepare("SELECT t.*, e.name AS eq, e.code FROM transactions t JOIN equipment e ON e.id=t.equipment_id
                    WHERE t.borrower_type='student' AND t.borrower_id=?
                    ORDER BY CASE t.status WHEN 'Pending' THEN 0 WHEN 'Borrowed' THEN 1 WHEN 'Rejected' THEN 2 ELSE 3 END, t.id DESC");
$s->execute([$bid]); $mine = $s->fetchAll();
$holding = array_sum(array_map(fn($r) => $r['status']==='Borrowed' ? $r['qty'] : 0, $mine));
$late = count(array_filter($mine, fn($r) => $r['status']==='Borrowed' && $r['due_date'] < date('Y-m-d')));
$search = trim($_GET['q'] ?? '');
$c = $pdo->prepare('SELECT * FROM equipment WHERE name LIKE ? OR category LIKE ? ORDER BY category, name');
$c->execute(["%$search%", "%$search%"]); $catalog = $c->fetchAll();
include $appRoot . '/includes/header.php'; ?>
<h2>My items</h2>
<div class="stats">
  <div class="stat"><b><?= $holding ?></b><span>Units you are holding</span></div>
  <div class="stat <?= $late ? 'warn' : '' ?>"><b><?= $late ?></b><span>Overdue</span></div>
  <div class="stat"><b><?= count($mine) ?></b><span>Requests and borrowings</span></div>
</div>
<?php if ($late): ?><div class="alert err">You have overdue items. Please return them to the equipment room.</div><?php endif; ?>

<section><h3>My borrowing history</h3>
<table><tr><th>Equipment</th><th>Qty</th><th>Requested / Borrowed</th><th>Due</th><th>Returned</th><th>Status</th></tr>
<?php foreach ($mine as $r):
  $o = $r['status']==='Borrowed' && $r['due_date'] < date('Y-m-d');
  $statusLabel = $r['status']==='Pending' ? 'Pending' : ($r['status']==='Rejected' ? 'Rejected' : ($r['status']==='Returned' ? ($r['return_condition'] ? 'Returned - ' . $r['return_condition'] : 'Returned') : ($o ? 'Overdue' : 'Approved / Borrowed')));
  $statusClass = $r['status']==='Rejected' || $o || ($r['status']==='Returned' && $r['return_condition']!=='Good')
      ? 'red' : ($r['status']==='Pending' ? 'amber' : 'green');
  $displayDate = in_array($r['status'], ['Pending','Rejected'], true) ? ($r['requested_at'] ?: $r['date_borrowed']) : $r['date_borrowed'];
?><tr class="borrow-row">
  <td><a class="borrow-detail-link" href="borrowed_detail.php?id=<?= (int)$r['id'] ?>&amp;from=my_items.php"><?= e($r['eq']) ?></a><br><small class="muted"><?= e($r['code']) ?></small></td><td><?= $r['qty'] ?></td>
  <td><?= e($displayDate) ?></td><td><?= e($r['due_date']) ?></td><td><?= e($r['date_returned'] ?: '-') ?></td>
  <td><span class="tag <?= e($statusClass) ?>"><?= e($statusLabel) ?></span>
    <?php if ($r['status']==='Rejected' && $r['rejection_reason']): ?><br><small class="muted"><?= e($r['rejection_reason']) ?></small><?php endif; ?></td></tr>
<?php endforeach; if (!$mine): ?><tr><td colspan="6" class="muted">You have not borrowed anything yet. Ask the property custodian to issue equipment to your ID.</td></tr><?php endif; ?></table></section>

<section><h3>Equipment catalog</h3>
<form class="search" method="get"><input name="q" placeholder="Search equipment or category" value="<?= e($search) ?>"><button class="btn">Search</button></form>
<table><tr><th>Name</th><th>Category</th><th>Location</th><th>Available</th><th></th></tr>
<?php foreach ($catalog as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['category']) ?></td><td><?= e($r['location']) ?></td>
  <td><span class="tag <?= $r['available_qty']==0?'red':'green' ?>"><?= $r['available_qty'] ?> of <?= $r['total_qty'] ?></span></td>
  <td><?php if ((int)$r['available_qty'] > 0): ?><a class="btn sm" href="borrow.php?equipment_id=<?= (int)$r['id'] ?>">Borrow</a><?php else: ?><span class="tag grey">Not available</span><?php endif; ?></td></tr>
<?php endforeach; if (!$catalog): ?><tr><td colspan="5" class="muted">No equipment matches your search.</td></tr><?php endif; ?></table></section>
<?php include $appRoot . '/includes/footer.php';
