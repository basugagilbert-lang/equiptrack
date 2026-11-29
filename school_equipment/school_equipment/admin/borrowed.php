<?php
require_once __DIR__ . '/../includes/admin_auth.php';
$title = 'Borrowed equipment';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : false;
    $condition = isset($_POST['condition']) && is_string($_POST['condition']) ? $_POST['condition'] : '';
    if ($id === false || $id < 1 || !in_array($condition, ['Good', 'Damaged', 'Lost'], true)) {
        flash('Choose a valid borrowing and return condition.', 'err');
        redirect('borrowed.php');
    }
    try {
        $pdo->beginTransaction();
        $find = $pdo->prepare("SELECT equipment_id, qty FROM transactions WHERE id=? AND status='Borrowed' FOR UPDATE");
        $find->execute([$id]);
        $transaction = $find->fetch();
        if (!$transaction || (int)$transaction['qty'] < 1) throw new RuntimeException('This borrowing is no longer active.');
        $equipmentQuery = $pdo->prepare('SELECT total_qty, available_qty FROM equipment WHERE id=? FOR UPDATE');
        $equipmentQuery->execute([(int)$transaction['equipment_id']]);
        $equipment = $equipmentQuery->fetch();
        if (!$equipment) throw new RuntimeException('The equipment record could not be found.');
        $quantity = (int)$transaction['qty'];
        if ($condition === 'Good' && (int)$equipment['available_qty'] + $quantity > (int)$equipment['total_qty']) {
            throw new RuntimeException('Returning these units would exceed the recorded total stock. Review the inventory first.');
        }
        $mark = $pdo->prepare(
            "UPDATE transactions SET status='Returned', date_returned=CURDATE(), return_condition=? WHERE id=? AND status='Borrowed'"
        );
        $mark->execute([$condition, $id]);
        if ($mark->rowCount() !== 1) throw new RuntimeException('This borrowing is no longer active.');
        if ($condition === 'Good') {
            $restore = $pdo->prepare('UPDATE equipment SET available_qty=available_qty+? WHERE id=?');
            $restore->execute([$quantity, (int)$transaction['equipment_id']]);
        } elseif ($condition === 'Lost') {
            $reduce = $pdo->prepare('UPDATE equipment SET total_qty=GREATEST(total_qty-?, 0) WHERE id=?');
            $reduce->execute([$quantity, (int)$transaction['equipment_id']]);
        }
        $pdo->commit();
        flash($condition === 'Good' ? 'Returned and restored to available stock.' : ($condition === 'Lost' ? 'Marked lost and total stock reduced.' : 'Marked returned as damaged; stock was not restored.'));
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash($exception->getMessage(), 'err');
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('Return could not be recorded. Please check the database and try again.', 'err');
    }
    redirect('borrowed.php');
}

$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$borrowerTypes = ['student' => 'Student', 'instructor' => 'Instructor', 'staff' => 'Staff'];
$typeFilter = isset($_GET['borrower_type']) && is_string($_GET['borrower_type']) ? $_GET['borrower_type'] : '';
if (!isset($borrowerTypes[$typeFilter])) $typeFilter = '';
$sql =
    "SELECT t.id, t.qty, t.date_borrowed, t.due_date, t.remarks, t.purpose, t.subject_class, t.borrower_type,
            e.name AS equipment_name, e.code,
            COALESCE(b.name, i.full_name, st.full_name) AS borrower_name,
            COALESCE(b.id_number, i.employee_id, st.employee_id) AS borrower_identifier
     FROM transactions t
     JOIN equipment e ON e.id=t.equipment_id
     LEFT JOIN borrowers b ON t.borrower_type='student' AND b.id=t.borrower_id
     LEFT JOIN instructors i ON t.borrower_type='instructor' AND i.id=t.borrower_id
     LEFT JOIN staff st ON t.borrower_type='staff' AND st.id=t.borrower_id
     WHERE t.status='Borrowed' AND
       (e.name LIKE ? OR e.code LIKE ? OR b.name LIKE ? OR b.id_number LIKE ? OR i.full_name LIKE ? OR i.employee_id LIKE ? OR st.full_name LIKE ? OR st.employee_id LIKE ?)";
$params = [];
$like = '%' . $search . '%';
$params = array_fill(0, 8, $like);
if ($typeFilter !== '') {
    $sql .= ' AND t.borrower_type=?';
    $params[] = $typeFilter;
}
$sql .= ' ORDER BY (t.due_date < CURDATE()) DESC, t.due_date, t.id';
$query = $pdo->prepare($sql);
$query->execute($params);
$rows = $query->fetchAll();
include __DIR__ . '/../includes/admin_header.php';
?>
<section>
  <div class="admin-section-title"><h2>Active borrowings</h2></div>
  <form method="get" class="search"><input name="q" placeholder="Search equipment or borrower" value="<?= e($search) ?>">
    <select name="borrower_type"><option value="">All borrower types</option>
      <?php foreach ($borrowerTypes as $type => $label): ?><option value="<?= e($type) ?>" <?= $typeFilter === $type ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select><button class="btn">Search</button></form>
  <div class="admin-table-wrap"><table>
    <tr><th>Equipment</th><th>Borrower type</th><th>Borrower</th><th>Qty</th><th>Borrowed</th><th>Due</th><th>Purpose / subject</th><th>Status</th><th>Mark as returned</th></tr>
    <?php foreach ($rows as $row): $overdue = $row['due_date'] < date('Y-m-d'); ?><tr>
      <td><?= e($row['equipment_name']) ?><br><small class="muted"><?= e($row['code']) ?></small></td>
      <td><span class="tag grey"><?= e($borrowerTypes[$row['borrower_type']] ?? 'Borrower') ?></span></td>
      <td><?= e($row['borrower_name'] ?? '-') ?><br><small class="muted"><?= e($row['borrower_identifier'] ?? '-') ?></small></td>
      <td><?= (int)$row['qty'] ?></td><td><?= e($row['date_borrowed']) ?></td><td><?= e($row['due_date']) ?></td>
      <td><?= e($row['purpose'] ?: $row['remarks'] ?: '-') ?><?= $row['subject_class'] ? '<br><small class="muted">' . e($row['subject_class']) . '</small>' : '' ?></td>
      <td><span class="tag <?= $overdue ? 'red' : 'green' ?>"><?= $overdue ? 'Overdue' : 'Borrowed' ?></span></td>
      <td><form method="post" class="admin-inline-form">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
        <select name="condition" aria-label="Condition on return"><option value="Good">Good</option><option value="Damaged">Damaged</option><option value="Lost">Lost</option></select>
        <button class="btn sm">Mark as Returned</button>
      </form></td>
    </tr><?php endforeach; if (!$rows): ?><tr><td colspan="9" class="muted">No active borrowings found.</td></tr><?php endif; ?>
  </table></div>
</section>
<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
