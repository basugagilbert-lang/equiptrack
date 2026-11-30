<?php
require_once __DIR__ . '/../includes/admin_auth.php';
$title = 'Requests';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : false;
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    if ($id === false || $id < 1) {
        flash('Choose a valid request.', 'err');
    } elseif ($action === 'approve') {
        try {
            $pdo->beginTransaction();
            $find = $pdo->prepare("SELECT equipment_id, qty, due_date FROM transactions WHERE id=? AND status='Pending' FOR UPDATE");
            $find->execute([$id]);
            $request = $find->fetch();
            if (!$request) throw new RuntimeException('This request is no longer pending.');
            $quantity = (int)$request['qty'];
            $dueDate = DateTime::createFromFormat('!Y-m-d', $request['due_date']);
            if ($quantity < 1 || !$dueDate || $dueDate->format('Y-m-d') !== $request['due_date']) {
                throw new RuntimeException('This request contains invalid borrowing details.');
            }
            $stock = $pdo->prepare('SELECT available_qty FROM equipment WHERE id=? FOR UPDATE');
            $stock->execute([(int)$request['equipment_id']]);
            $equipment = $stock->fetch();
            if (!$equipment || (int)$equipment['available_qty'] < $quantity) {
                throw new RuntimeException('Not enough stock to approve this request.');
            }
            $deduct = $pdo->prepare('UPDATE equipment SET available_qty=available_qty-? WHERE id=? AND available_qty>=?');
            $deduct->execute([$quantity, (int)$request['equipment_id'], $quantity]);
            if ($deduct->rowCount() !== 1) throw new RuntimeException('Not enough stock to approve this request.');
            $approve = $pdo->prepare(
                "UPDATE transactions SET status='Borrowed', date_borrowed=COALESCE(date_needed, CURDATE()), approved_by=?, approved_at=NOW()
                 WHERE id=? AND status='Pending'"
            );
            $approve->execute([(int)$_SESSION['admin_id'], $id]);
            if ($approve->rowCount() !== 1) throw new RuntimeException('This request is no longer pending.');
            $pdo->commit();
            flash('Request approved.');
        } catch (RuntimeException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash($exception->getMessage(), 'err');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('Request could not be approved. Check the transaction schema and try again.', 'err');
        }
    } elseif ($action === 'reject') {
        $reason = isset($_POST['reason']) && is_string($_POST['reason']) ? trim($_POST['reason']) : '';
        if (strlen($reason) > 255) {
            flash('Rejection reason must be 255 characters or fewer.', 'err');
        } else {
            try {
                $reject = $pdo->prepare(
                    "UPDATE transactions SET status='Rejected', rejected_by=?, rejected_at=NOW(), rejection_reason=?
                     WHERE id=? AND status='Pending'"
                );
                $reject->execute([(int)$_SESSION['admin_id'], $reason !== '' ? $reason : null, $id]);
                flash($reject->rowCount() === 1 ? 'Request rejected.' : 'This request is no longer pending.', $reject->rowCount() === 1 ? 'ok' : 'err');
            } catch (PDOException $exception) {
                flash('Request could not be rejected. Check the transaction schema and try again.', 'err');
            }
        }
    } else {
        flash('Choose approve or reject.', 'err');
    }
    redirect('requests.php');
}

$borrowerTypes = ['student' => 'Student', 'instructor' => 'Instructor', 'staff' => 'Staff'];
$typeFilter = isset($_GET['borrower_type']) && is_string($_GET['borrower_type']) ? $_GET['borrower_type'] : '';
if (!isset($borrowerTypes[$typeFilter])) $typeFilter = '';
$requestsSql =
    "SELECT t.id, t.qty, t.requested_at, t.date_borrowed, t.date_needed, t.time_needed,
            t.due_date, t.remarks, t.purpose, t.subject_class, t.borrower_type,
            e.name AS equipment_name, e.code, e.available_qty,
            COALESCE(b.name, i.full_name, st.full_name) AS borrower_name,
            COALESCE(b.id_number, i.employee_id, st.employee_id) AS borrower_identifier
     FROM transactions t
     JOIN equipment e ON e.id=t.equipment_id
     LEFT JOIN borrowers b ON t.borrower_type='student' AND b.id=t.borrower_id
     LEFT JOIN instructors i ON t.borrower_type='instructor' AND i.id=t.borrower_id
     LEFT JOIN staff st ON t.borrower_type='staff' AND st.id=t.borrower_id
     WHERE t.status='Pending'";
$requestParams = [];
if ($typeFilter !== '') {
    $requestsSql .= ' AND t.borrower_type=?';
    $requestParams[] = $typeFilter;
}
$requestsSql .= ' ORDER BY t.requested_at, t.id';
$requestQuery = $pdo->prepare($requestsSql);
$requestQuery->execute($requestParams);
$requests = $requestQuery->fetchAll();
include __DIR__ . '/../includes/admin_header.php';
?>
<section>
  <h2>Pending Borrowing Requests</h2>
  <form method="get" class="search"><select name="borrower_type"><option value="">All Borrower Types</option>
    <?php foreach ($borrowerTypes as $type => $label): ?><option value="<?= e($type) ?>" <?= $typeFilter === $type ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
  </select><button class="btn">Filter</button></form>
  <div class="admin-table-wrap"><table>
    <tr><th>Borrower Type</th><th>Borrower</th><th>Equipment</th><th>Qty</th><th>Requested / Needed</th><th>Due</th><th>Purpose / Class</th><th>Available</th><th>Decision</th></tr>
    <?php foreach ($requests as $request): ?><tr>
      <td><span class="tag grey"><?= e($borrowerTypes[$request['borrower_type']] ?? 'Borrower') ?></span></td>
      <td><?= e($request['borrower_name'] ?? '-') ?><br><small class="muted"><?= e($request['borrower_identifier'] ?? '-') ?></small></td>
      <td><?= e($request['equipment_name']) ?><br><small class="muted"><?= e($request['code']) ?></small></td>
      <td><?= (int)$request['qty'] ?></td><td><?= e($request['requested_at'] ?: $request['date_borrowed']) ?><br><small class="muted">Needed: <?= e($request['date_needed'] ?: '-') ?><?= $request['time_needed'] ? ' ' . e(substr($request['time_needed'], 0, 5)) : '' ?></small></td>
      <td><?= e($request['due_date']) ?></td><td><?= e($request['purpose'] ?: $request['remarks'] ?: '-') ?><?= $request['subject_class'] ? '<br><small class="muted">' . e($request['subject_class']) . '</small>' : '' ?></td><td><?= (int)$request['available_qty'] ?></td>
      <td class="row-actions">
        <form method="post" class="admin-inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$request['id'] ?>">
          <input type="hidden" name="action" value="approve"><button class="btn sm">Approve</button></form>
        <form method="post" class="admin-inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$request['id'] ?>">
          <input type="hidden" name="action" value="reject"><input name="reason" maxlength="255" placeholder="Optional Reason">
          <button class="btn sm ghost">Reject</button></form>
      </td>
    </tr><?php endforeach; if (!$requests): ?><tr><td colspan="9" class="muted">There Are No Pending Requests.</td></tr><?php endif; ?>
  </table></div>
</section>
<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
