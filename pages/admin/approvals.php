<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php'; require_login();
if (!is_admin()) { http_response_code(403); exit('Not allowed'); }
$title = 'Approvals';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) && is_scalar($_POST['id']) ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : false;
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    if ($id === false || $id < 1) {
        flash('Select a valid request.', 'err');
    } elseif ($action === 'approve') {
        try {
            $pdo->beginTransaction();
            $s = $pdo->prepare("SELECT equipment_id, qty, due_date FROM transactions WHERE id=? AND status='Pending' FOR UPDATE");
            $s->execute([$id]); $request = $s->fetch();
            if (!$request) throw new RuntimeException('This request is no longer pending.');
            $qty = (int)$request['qty'];
            if ($qty < 1) throw new RuntimeException('This request has an invalid quantity.');
            $dueDate = DateTime::createFromFormat('!Y-m-d', $request['due_date']);
            if (!$dueDate || $dueDate->format('Y-m-d') !== $request['due_date']) {
                throw new RuntimeException('This request has an invalid due date.');
            }

            $s = $pdo->prepare('SELECT available_qty FROM equipment WHERE id=? FOR UPDATE');
            $s->execute([$request['equipment_id']]); $equipment = $s->fetch();
            if (!$equipment || (int)$equipment['available_qty'] < $qty) {
                throw new RuntimeException('Not enough stock to approve this request.');
            }

            $s = $pdo->prepare('UPDATE equipment SET available_qty = available_qty - ? WHERE id=? AND available_qty >= ?');
            $s->execute([$qty, $request['equipment_id'], $qty]);
            if ($s->rowCount() !== 1) throw new RuntimeException('Not enough stock to approve this request.');

            $s = $pdo->prepare("UPDATE transactions SET status='Borrowed', date_borrowed=CURDATE(), approved_by=?, approved_at=NOW()
                                WHERE id=? AND status='Pending'");
            $s->execute([$_SESSION['uid'], $id]);
            if ($s->rowCount() !== 1) throw new RuntimeException('This request is no longer pending.');
            $pdo->commit();
            flash('Request approved.');
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash($ex->getMessage(), 'err');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('The request could not be approved. Please try again.', 'err');
        }
    } elseif ($action === 'reject') {
        $reason = isset($_POST['reason']) && is_string($_POST['reason']) ? trim($_POST['reason']) : '';
        if (strlen($reason) > 255) {
            flash('Rejection reason must be 255 characters or fewer.', 'err');
        } else {
            try {
                $s = $pdo->prepare("UPDATE transactions
                                    SET status='Rejected', rejected_by=?, rejected_at=NOW(), rejection_reason=?
                                    WHERE id=? AND status='Pending'");
                $s->execute([$_SESSION['uid'], $reason !== '' ? $reason : null, $id]);
                flash($s->rowCount() === 1 ? 'Request rejected.' : 'This request is no longer pending.', $s->rowCount() === 1 ? 'ok' : 'err');
            } catch (PDOException $ex) {
                flash('The request could not be rejected. Please try again.', 'err');
            }
        }
    } else {
        flash('Choose approve or reject.', 'err');
    }
    redirect('approvals.php');
}

$s = $pdo->query("SELECT t.id, t.qty, t.date_borrowed, t.requested_at, t.due_date, t.remarks,
                         e.name AS equipment_name, e.code, e.available_qty,
                         b.name AS borrower_name, b.id_number
                  FROM transactions t
                  JOIN equipment e ON e.id=t.equipment_id
                  JOIN borrowers b ON b.id=t.borrower_id
                  WHERE t.status='Pending'
                  ORDER BY t.requested_at, t.id");
$requests = $s->fetchAll();
include $appRoot . '/includes/header.php'; ?>
<h2>Pending approvals</h2>
<table>
  <tr><th>Borrower</th><th>Equipment</th><th>Qty</th><th>Date requested</th><th>Due date</th><th>Notes</th><th>Available</th><th>Actions</th></tr>
  <?php foreach ($requests as $r): ?>
  <tr>
    <td><?= e($r['borrower_name']) ?><br><small class="muted"><?= e($r['id_number']) ?></small></td>
    <td><?= e($r['equipment_name']) ?><br><small class="muted"><?= e($r['code']) ?></small></td>
    <td><?= (int)$r['qty'] ?></td>
    <td><?= e($r['requested_at'] ?: $r['date_borrowed']) ?></td>
    <td><?= e($r['due_date']) ?></td>
    <td><?= e($r['remarks'] ?: '-') ?></td>
    <td><?= (int)$r['available_qty'] ?></td>
    <td class="row-actions">
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="approve"><button class="btn sm">Approve</button></form>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="reject"><input name="reason" maxlength="255" placeholder="Optional reason"><button class="btn sm ghost">Reject</button></form>
    </td>
  </tr>
  <?php endforeach; if (!$requests): ?><tr><td colspan="8" class="muted">There are no pending requests.</td></tr><?php endif; ?>
</table>
<?php include $appRoot . '/includes/footer.php';
