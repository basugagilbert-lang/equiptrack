<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php'; require_admin(); $title = 'Transactions';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : false;
    $cond = isset($_POST['condition']) && is_string($_POST['condition']) ? $_POST['condition'] : '';
    if ($id === false || $id < 1 || !in_array($cond, ['Good','Damaged','Lost'], true)) {
        flash('Choose a valid borrowing and return condition.', 'err');
        redirect('transactions.php');
    }
    $pdo->beginTransaction();
    $s = $pdo->prepare("SELECT * FROM transactions WHERE id=? AND status='Borrowed' FOR UPDATE");
    $s->execute([$id]);
    $t = $s->fetch();
    if ($t) {
        $inventory = $pdo->prepare('SELECT total_qty, available_qty FROM equipment WHERE id=? FOR UPDATE');
        $inventory->execute([(int)$t['equipment_id']]);
        $equipment = $inventory->fetch();
        $quantity = (int)$t['qty'];
        if (!$equipment || $quantity < 1
            || ($cond === 'Good' && (int)$equipment['available_qty'] + $quantity > (int)$equipment['total_qty'])
            || ($cond === 'Lost' && (int)$equipment['total_qty'] < $quantity)) {
            $pdo->rollBack();
            flash('Inventory quantities are inconsistent. Review the equipment record before recording this return.', 'err');
            redirect('transactions.php');
        }
        $mark = $pdo->prepare(
            "UPDATE transactions SET status='Returned', date_returned=CURDATE(), return_condition=? WHERE id=? AND status='Borrowed'"
        );
        $mark->execute([$cond, $id]);
        if ($mark->rowCount() !== 1) {
            $pdo->rollBack();
            flash('This borrowing is no longer active.', 'err');
            redirect('transactions.php');
        }
        if ($cond === 'Good') {
            $pdo->prepare('UPDATE equipment SET available_qty=available_qty+? WHERE id=?')
                ->execute([$quantity, (int)$t['equipment_id']]);
        } elseif ($cond === 'Lost') {
            $pdo->prepare('UPDATE equipment SET total_qty=total_qty-? WHERE id=?')
                ->execute([$quantity, (int)$t['equipment_id']]);
        }
        $pdo->commit();
        flash($cond === 'Good' ? 'Returned and back in stock.' : ($cond === 'Lost' ? 'Marked as lost. Total quantity reduced.' : 'Returned as damaged. Not added back to available stock.'));
    } else {
        $pdo->rollBack();
        flash('This borrowing is no longer active.', 'err');
    }
    $currentStatus = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
    redirect('transactions.php?' . http_build_query(['status' => $currentStatus]));
}

$status = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$where = '(e.name LIKE :q OR b.name LIKE :q OR b.id_number LIKE :q)';
if ($status === 'borrowed') $where .= " AND t.status='Borrowed'";
if ($status === 'overdue')  $where .= " AND t.status='Borrowed' AND t.due_date < CURDATE()";
if ($status === 'returned') $where .= " AND t.status='Returned'";
if ($status === 'pending') $where .= " AND t.status='Pending'";
if ($status === 'rejected') $where .= " AND t.status='Rejected'";
$s = $pdo->prepare("SELECT t.*, e.name AS eq, e.code, b.name AS bn, b.id_number,
                           approver.full_name AS approved_by_name, rejecter.full_name AS rejected_by_name
    FROM transactions t
    JOIN equipment e ON e.id=t.equipment_id
    JOIN borrowers b ON b.id=t.borrower_id
    LEFT JOIN users approver ON approver.id=t.approved_by
    LEFT JOIN users rejecter ON rejecter.id=t.rejected_by
    WHERE $where ORDER BY t.id DESC");
$s->execute([':q' => "%$search%"]); $rows = $s->fetchAll();
include $appRoot . '/includes/header.php'; ?>
<h2>Transactions</h2>
<form class="search" method="get">
  <input name="q" placeholder="Search equipment, borrower or ID" value="<?= e($search) ?>">
  <select name="status"><?php foreach (['' => 'All', 'pending' => 'Pending', 'borrowed' => 'Approved / Borrowed', 'overdue' => 'Overdue', 'returned' => 'Returned', 'rejected' => 'Rejected'] as $k => $v): ?>
    <option value="<?= $k ?>" <?= $status===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select>
  <button class="btn">Filter</button>
</form>
<table><tr><th>#</th><th>Equipment</th><th>Borrower</th><th>Qty</th><th>Requested</th><th>Borrowed</th><th>Due</th><th>Returned</th><th>Status</th><th>Approved by / at</th><th>Rejected by / at</th><th>Return</th></tr>
<?php foreach ($rows as $r):
  $late = $r['status']==='Borrowed' && $r['due_date'] < date('Y-m-d');
  $statusLabel = $r['status']==='Pending' ? 'Pending' : ($r['status']==='Rejected' ? 'Rejected' : ($r['status']==='Returned' ? ($r['return_condition'] ? 'Returned - ' . $r['return_condition'] : 'Returned') : ($late ? 'Overdue' : 'Approved / Borrowed')));
  $statusClass = $r['status']==='Rejected' || $late || ($r['status']==='Returned' && $r['return_condition']!=='Good')
      ? 'red' : ($r['status']==='Pending' ? 'amber' : 'green');
?><tr class="borrow-row">
  <td><?= (int)$r['id'] ?></td><td><a class="borrow-detail-link" href="borrowed_detail.php?id=<?= (int)$r['id'] ?>&amp;from=transactions.php"><?= e($r['eq']) ?></a><br><small class="muted"><?= e($r['code']) ?></small></td>
  <td><?= e($r['bn']) ?><br><small class="muted"><?= e($r['id_number']) ?></small></td><td><?= (int)$r['qty'] ?></td>
  <td><?= e($r['requested_at'] ?: '-') ?></td><td><?= e(in_array($r['status'], ['Pending','Rejected'], true) ? '-' : $r['date_borrowed']) ?></td><td><?= e($r['due_date']) ?></td><td><?= e($r['date_returned'] ?: '-') ?></td>
  <td><span class="tag <?= e($statusClass) ?>"><?= e($statusLabel) ?></span><?php if ($r['status']==='Rejected' && $r['rejection_reason']): ?><br><small class="muted"><?= e($r['rejection_reason']) ?></small><?php endif; ?></td>
  <td><?= e($r['approved_by_name'] ?: '-') ?><?php if ($r['approved_at']): ?><br><small class="muted"><?= e($r['approved_at']) ?></small><?php endif; ?></td>
  <td><?= e($r['rejected_by_name'] ?: '-') ?><?php if ($r['rejected_at']): ?><br><small class="muted"><?= e($r['rejected_at']) ?></small><?php endif; ?></td>
  <td><?php if ($r['status'] === 'Borrowed'): ?>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
      <select name="condition"><option>Good</option><option>Damaged</option><option>Lost</option></select><button class="btn sm">Return</button></form>
  <?php endif; ?></td>
</tr><?php endforeach; if (!$rows): ?><tr><td colspan="12" class="muted">No transactions match this filter.</td></tr><?php endif; ?></table>
<?php include $appRoot . '/includes/footer.php';
