<?php
require_once __DIR__ . '/../includes/borrower_auth.php';
$title = 'Request Equipment';
$type = $borrowerType;
$id = (int)$borrowerUserId;
$rules = get_rules($type);
$error = '';
$today = date('Y-m-d');
$values = [
    'equipment_id' => isset($_GET['equipment_id']) && is_string($_GET['equipment_id']) ? $_GET['equipment_id'] : '',
    'qty' => '1',
    'date_needed' => $today,
    'time_needed' => '',
    'due_date' => date('Y-m-d', strtotime('+' . (int)$rules['max_borrow_days'] . ' days')),
    'purpose' => '',
    'subject_class' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : 'request';
    if ($action === 'cancel') {
        $transactionId = isset($_POST['transaction_id']) ? filter_var($_POST['transaction_id'], FILTER_VALIDATE_INT) : false;
        if ($transactionId === false || $transactionId < 1) {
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

    foreach (array_keys($values) as $key) {
        $values[$key] = isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
    }
    $equipmentId = filter_var($values['equipment_id'], FILTER_VALIDATE_INT);
    $quantity = filter_var($values['qty'], FILTER_VALIDATE_INT);
    $dateNeeded = DateTime::createFromFormat('!Y-m-d', $values['date_needed']);
    $dueDate = DateTime::createFromFormat('!Y-m-d', $values['due_date']);
    $purpose = $values['purpose'];
    $subjectClass = $values['subject_class'];
    $timeNeeded = $values['time_needed'];

    if ($equipmentId === false || $equipmentId < 1) {
        $error = 'Choose a valid equipment item.';
    } elseif ($quantity === false || $quantity < 1 || $quantity > (int)$rules['max_items_per_request']) {
        $error = 'Quantity must be between 1 and your per-request limit of ' . (int)$rules['max_items_per_request'] . '.';
    } elseif (!$dateNeeded || $dateNeeded->format('Y-m-d') !== $values['date_needed'] || $values['date_needed'] < $today) {
        $error = 'Date needed must be a valid date today or later.';
    } elseif (!$dueDate || $dueDate->format('Y-m-d') !== $values['due_date'] || $dueDate < $dateNeeded) {
        $error = 'Return date must be valid and not earlier than the date needed.';
    } elseif ($dateNeeded->diff($dueDate)->days > (int)$rules['max_borrow_days']) {
        $error = 'The maximum borrow period for your role is ' . (int)$rules['max_borrow_days'] . ' days.';
    } elseif ($purpose === '' || strlen($purpose) > 2000) {
        $error = 'Purpose is required and must be 2000 characters or fewer.';
    } elseif ($type === 'instructor' && ($subjectClass === '' || strlen($subjectClass) > 255)) {
        $error = 'Subject, class, and room are required for instructor requests (255 characters or fewer).';
    } elseif ($type !== 'instructor' && strlen($subjectClass) > 255) {
        $error = $type === 'staff'
            ? 'Office/event/activity must be 255 characters or fewer.'
            : 'Subject/class/room must be 255 characters or fewer.';
    } elseif ($timeNeeded !== '' && !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $timeNeeded)) {
        $error = 'Enter a valid time needed.';
    } else {
        try {
            $pdo->beginTransaction();
            $overdue = $pdo->prepare(
                "SELECT COUNT(*) FROM transactions
                 WHERE borrower_type=? AND borrower_id=? AND status='Borrowed' AND due_date<CURDATE()"
            );
            $overdue->execute([$type, $id]);
            if ((int)$overdue->fetchColumn() > 0) {
                throw new RuntimeException('You have overdue equipment. Return it before making a new request.');
            }
            $stock = $pdo->prepare('SELECT id, available_qty FROM equipment WHERE id=? FOR UPDATE');
            $stock->execute([(int)$equipmentId]);
            $equipment = $stock->fetch();
            if (!$equipment) throw new RuntimeException('Equipment not found.');
            if ((int)$equipment['available_qty'] < $quantity) {
                throw new RuntimeException('There is not enough available stock for that quantity.');
            }

            $subjectValue = $type === 'instructor' ? $subjectClass : ($subjectClass !== '' ? $subjectClass : null);
            $timeValue = $timeNeeded !== '' ? $timeNeeded . ':00' : null;
            if ((int)$rules['auto_approve'] === 1) {
                $deduct = $pdo->prepare('UPDATE equipment SET available_qty=available_qty-? WHERE id=? AND available_qty>=?');
                $deduct->execute([$quantity, (int)$equipmentId, $quantity]);
                if ($deduct->rowCount() !== 1) throw new RuntimeException('Stock changed while saving. Please try again.');
                $insert = $pdo->prepare(
                    "INSERT INTO transactions
                     (equipment_id, borrower_id, borrower_type, qty, date_borrowed, due_date, status, requested_at,
                      purpose, subject_class, date_needed, time_needed, approved_at)
                     VALUES (?, ?, ?, ?, ?, ?, 'Borrowed', NOW(), ?, ?, ?, ?, NOW())"
                );
                $insert->execute([
                    (int)$equipmentId, $id, $type, $quantity, $values['date_needed'], $values['due_date'],
                    $purpose, $subjectValue, $values['date_needed'], $timeValue,
                ]);
                $success = 'Request approved automatically and equipment reserved.';
            } else {
                $insert = $pdo->prepare(
                    "INSERT INTO transactions
                     (equipment_id, borrower_id, borrower_type, qty, date_borrowed, due_date, status, requested_at,
                      purpose, subject_class, date_needed, time_needed)
                     VALUES (?, ?, ?, ?, CURDATE(), ?, 'Pending', NOW(), ?, ?, ?, ?)"
                );
                $insert->execute([
                    (int)$equipmentId, $id, $type, $quantity, $values['due_date'],
                    $purpose, $subjectValue, $values['date_needed'], $timeValue,
                ]);
                $success = 'Request submitted and waiting for admin approval.';
            }
            $pdo->commit();
            flash($success);
            redirect('dashboard.php');
        } catch (RuntimeException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'The request could not be saved. Check that the borrower migration has been applied.';
        }
    }
}

$equipmentList = $pdo->query('SELECT id, code, name, available_qty FROM equipment ORDER BY name')->fetchAll();
$selectedEquipment = filter_var($values['equipment_id'], FILTER_VALIDATE_INT);
$overdueQuery = $pdo->prepare(
    "SELECT COUNT(*) FROM transactions WHERE borrower_type=? AND borrower_id=? AND status='Borrowed' AND due_date<CURDATE()"
);
$overdueQuery->execute([$type, $id]);
$hasOverdue = (int)$overdueQuery->fetchColumn() > 0;
include __DIR__ . '/../includes/borrower_header.php';
?>
<?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="form-card">
  <h2>Request equipment</h2>
  <?php if ($hasOverdue): ?><div class="alert err">You have overdue equipment; new requests are blocked.</div><?php endif; ?>
  <p class="muted">Limit: <?= (int)$rules['max_items_per_request'] ?> items per request, up to <?= (int)$rules['max_borrow_days'] ?> days.</p>
  <form method="post" class="grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="request">
    <label>Equipment<select name="equipment_id" required>
      <option value="">Select equipment</option>
      <?php foreach ($equipmentList as $item): ?>
      <option value="<?= (int)$item['id'] ?>" <?= (int)$selectedEquipment === (int)$item['id'] ? 'selected' : '' ?>>
        <?= e($item['name'] . ' (' . $item['code'] . ') - ' . $item['available_qty'] . ' available') ?>
      </option>
      <?php endforeach; ?>
    </select></label>
    <label>Quantity<input type="number" name="qty" min="1" max="<?= (int)$rules['max_items_per_request'] ?>" value="<?= e($values['qty']) ?>" required></label>
    <label>Date needed<input type="date" name="date_needed" min="<?= e($today) ?>" value="<?= e($values['date_needed']) ?>" required></label>
    <label>Time needed (optional)<input type="time" name="time_needed" value="<?= e($values['time_needed']) ?>"></label>
    <label>Return date<input type="date" name="due_date" min="<?= e($today) ?>" value="<?= e($values['due_date']) ?>" required></label>
    <label class="wide">Purpose<textarea name="purpose" rows="3" maxlength="2000" required><?= e($values['purpose']) ?></textarea></label>
    <?php if ($type === 'instructor'): ?>
    <label class="wide">Subject / class / room<input name="subject_class" maxlength="255" required value="<?= e($values['subject_class']) ?>"></label>
    <?php elseif ($type === 'staff'): ?>
    <label class="wide">Office / event / activity (optional)<input name="subject_class" maxlength="255" value="<?= e($values['subject_class']) ?>"></label>
    <?php endif; ?>
    <div class="actions"><button class="btn" <?= $hasOverdue || !$equipmentList ? 'disabled' : '' ?>>Submit request</button>
      <a class="btn ghost" href="dashboard.php">Cancel</a></div>
  </form>
</section>
<?php include __DIR__ . '/../includes/borrower_footer.php'; ?>
