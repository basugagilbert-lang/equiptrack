<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php'; require_once $appRoot . '/includes/borrower.php'; require_login(); $title = 'Borrow Equipment';
$isAdmin = is_admin();
$studentRules = $isAdmin ? null : get_rules('student');
$error = '';
$requestedId = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['equipment_id'] ?? null) : ($_GET['equipment_id'] ?? null);
$equipmentId = null;
if ($requestedId !== null && $requestedId !== '') {
    $validId = is_scalar($requestedId) ? filter_var($requestedId, FILTER_VALIDATE_INT) : false;
    if ($validId === false || $validId < 1) $error = 'Select a valid equipment item.';
    else $equipmentId = (int)$validId;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = 'Select a valid equipment item.';
}

$equipment = null;
if ($equipmentId !== null) {
    $s = $pdo->prepare('SELECT id, name, code, available_qty FROM equipment WHERE id=?');
    $s->execute([$equipmentId]); $equipment = $s->fetch();
    if (!$equipment) $error = 'Equipment not found.';
}

$borrowers = $isAdmin ? $pdo->query('SELECT id, name, id_number FROM borrowers ORDER BY name')->fetchAll() : [];
$ownBorrower = null;
if (!$isAdmin && !empty($_SESSION['bid'])) {
    $s = $pdo->prepare('SELECT id, name, id_number FROM borrowers WHERE id=?');
    $s->execute([$_SESSION['bid']]); $ownBorrower = $s->fetch();
}
$ownOverdue = 0;
if (!$isAdmin && !empty($_SESSION['bid'])) {
    $s = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE borrower_type='student' AND borrower_id=? AND status='Borrowed' AND due_date<CURDATE()");
    $s->execute([(int)$_SESSION['bid']]);
    $ownOverdue = (int)$s->fetchColumn();
}

$today = date('Y-m-d');
$qtyValue = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? (isset($_POST['qty']) && is_scalar($_POST['qty']) ? (string)$_POST['qty'] : '')
    : '1';
$dueValue = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? (isset($_POST['due_date']) && is_string($_POST['due_date']) ? $_POST['due_date'] : '')
    : date('Y-m-d', strtotime('+1 day'));
$remarksValue = isset($_POST['remarks']) && is_string($_POST['remarks']) ? trim($_POST['remarks']) : '';
$selectedBorrower = isset($_POST['borrower_id']) && is_scalar($_POST['borrower_id'])
    ? filter_var($_POST['borrower_id'], FILTER_VALIDATE_INT) : false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '' && $equipment) {
    $qty = filter_var($qtyValue, FILTER_VALIDATE_INT);
    $dueDate = $dueValue;
    $dueDateObject = DateTime::createFromFormat('!Y-m-d', $dueDate);
    if ($qty === false || $qty < 1) {
        $error = 'Quantity must be a whole number greater than zero.';
    } elseif (!$dueDateObject || $dueDateObject->format('Y-m-d') !== $dueDate) {
        $error = 'Enter a valid due date.';
    } elseif ($dueDate < $today) {
        $error = 'Due date cannot be earlier than today.';
    } elseif (!$isAdmin && $qty > (int)$studentRules['max_items_per_request']) {
        $error = 'Your maximum quantity per request is ' . (int)$studentRules['max_items_per_request'] . '.';
    } elseif (!$isAdmin && $dueDateObject->diff(new DateTime($today))->days > (int)$studentRules['max_borrow_days']) {
        $error = 'Your maximum borrow period is ' . (int)$studentRules['max_borrow_days'] . ' days.';
    } elseif (!$isAdmin && $ownOverdue > 0) {
        $error = 'You have overdue equipment. Return it before making a new request.';
    } elseif ($isAdmin && ($selectedBorrower === false || $selectedBorrower < 1)) {
        $error = 'Select a borrower.';
    } elseif (!$isAdmin && !$ownBorrower) {
        $error = 'Your borrower profile could not be found. Please contact the property custodian.';
    } else {
        $borrowerId = $isAdmin ? (int)$selectedBorrower : (int)$ownBorrower['id'];
        try {
            $pdo->beginTransaction();
            $s = $pdo->prepare('SELECT name, available_qty FROM equipment WHERE id=? FOR UPDATE');
            $s->execute([$equipmentId]); $lockedEquipment = $s->fetch();
            if (!$lockedEquipment) throw new RuntimeException('Equipment not found.');
            if ((int)$lockedEquipment['available_qty'] < $qty) {
                throw new RuntimeException('Only ' . (int)$lockedEquipment['available_qty'] . ' unit(s) are currently available.');
            }
            $s = $pdo->prepare('SELECT id FROM borrowers WHERE id=?');
            $s->execute([$borrowerId]);
            if (!$s->fetchColumn()) throw new RuntimeException('The selected borrower could not be found.');

            if ($isAdmin) {
                $s = $pdo->prepare("INSERT INTO transactions (equipment_id,borrower_id,borrower_type,qty,date_borrowed,due_date,status,requested_at,approved_by,approved_at,remarks,issued_by)
                                    VALUES (?,?,'student',?,?,?,'Borrowed',NOW(),?,NOW(),?,?)");
                $s->execute([$equipmentId, $borrowerId, $qty, $today, $dueDate, $_SESSION['uid'], $remarksValue, $_SESSION['uid']]);
                $s = $pdo->prepare('UPDATE equipment SET available_qty = available_qty - ? WHERE id=? AND available_qty >= ?');
                $s->execute([$qty, $equipmentId, $qty]);
                if ($s->rowCount() !== 1) throw new RuntimeException('The available quantity changed. Please try again.');
            } elseif ((int)$studentRules['auto_approve'] === 1) {
                $s = $pdo->prepare('UPDATE equipment SET available_qty = available_qty - ? WHERE id=? AND available_qty >= ?');
                $s->execute([$qty, $equipmentId, $qty]);
                if ($s->rowCount() !== 1) throw new RuntimeException('The available quantity changed. Please try again.');
                $s = $pdo->prepare("INSERT INTO transactions
                    (equipment_id,borrower_id,borrower_type,qty,date_borrowed,due_date,status,requested_at,purpose,date_needed,approved_at,remarks,issued_by)
                    VALUES (?,?,'student',?,?,?,'Borrowed',NOW(),?,?,NOW(),?,NULL)");
                $s->execute([$equipmentId, $borrowerId, $qty, $today, $dueDate, $remarksValue ?: null, $today, $remarksValue]);
            } else {
                $s = $pdo->prepare("INSERT INTO transactions
                    (equipment_id,borrower_id,borrower_type,qty,date_borrowed,due_date,status,requested_at,purpose,date_needed,remarks,issued_by)
                    VALUES (?,?,'student',?,?,?,'Pending',NOW(),?,?,?,NULL)");
                $s->execute([$equipmentId, $borrowerId, $qty, $today, $dueDate, $remarksValue ?: null, $today, $remarksValue]);
            }
            $pdo->commit();
            flash($isAdmin ? 'Borrowing approved and recorded.' : ((int)$studentRules['auto_approve'] === 1
                ? 'Request approved automatically and equipment reserved.'
                : 'Request sent. Waiting for admin approval.'));
            redirect($isAdmin ? 'transactions.php' : 'my_items.php');
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $ex->getMessage();
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'The borrowing could not be saved. Please try again.';
        }
    }
}

$availableEquipment = [];
if (!$equipmentId || !$equipment) {
    $availableEquipment = $pdo->query('SELECT id, name, code, available_qty FROM equipment WHERE available_qty > 0 ORDER BY name')->fetchAll();
}
$cancelUrl = $isAdmin ? 'equipment.php' : 'my_items.php';
$canBorrow = $equipment && (int)$equipment['available_qty'] > 0
    && ($isAdmin ? count($borrowers) > 0 : ((bool)$ownBorrower && $ownOverdue === 0));
if ($equipment && (int)$equipment['available_qty'] < 1 && $error === '') $error = 'This equipment is not currently available.';
if ($equipment && $isAdmin && !$borrowers && $error === '') $error = 'Add a borrower before issuing equipment.';
if ($equipment && !$isAdmin && !$ownBorrower && $error === '') $error = 'Your borrower profile could not be found. Please contact the property custodian.';
include $appRoot . '/includes/header.php'; ?>
<h2>Borrow equipment</h2>
<?php if ($error): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>

<?php if (!$equipment): ?>
<section class="form-card">
  <h3>Select equipment</h3>
  <?php if ($availableEquipment): ?>
  <form method="get" action="borrow.php" class="search">
    <select name="equipment_id" required>
      <option value="">Select available equipment</option>
      <?php foreach ($availableEquipment as $item): ?>
      <option value="<?= (int)$item['id'] ?>"><?= e($item['name'] . ' (' . $item['code'] . ') - ' . $item['available_qty'] . ' available') ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn">Continue</button>
    <a class="btn ghost" href="<?= e($cancelUrl) ?>">Cancel</a>
  </form>
  <?php else: ?><p class="muted">No equipment is currently available.</p><a class="btn ghost" href="<?= e($cancelUrl) ?>">Cancel</a><?php endif; ?>
</section>
<?php else: ?>
<section class="form-card">
  <h3><?= e($equipment['name']) ?> <small class="muted">(<?= e($equipment['code']) ?>)</small></h3>
  <?php if (!$isAdmin): ?><p class="muted">Limit: <?= (int)$studentRules['max_items_per_request'] ?> items per request; up to <?= (int)$studentRules['max_borrow_days'] ?> days.</p><?php endif; ?>
  <?php if ($canBorrow): ?>
  <form method="post" action="borrow.php?equipment_id=<?= (int)$equipment['id'] ?>" class="grid">
    <?= csrf_field() ?>
    <input type="hidden" name="equipment_id" value="<?= (int)$equipment['id'] ?>">
    <label>Equipment<input value="<?= e($equipment['name'] . ' (' . $equipment['code'] . ')') ?>" readonly></label>
    <?php if ($isAdmin): ?>
    <label>Borrower<select name="borrower_id" required>
      <option value="">Select borrower</option>
      <?php foreach ($borrowers as $borrower): ?>
      <option value="<?= (int)$borrower['id'] ?>" <?= (int)$selectedBorrower === (int)$borrower['id'] ? 'selected' : '' ?>><?= e($borrower['name'] . ' (' . $borrower['id_number'] . ')') ?></option>
      <?php endforeach; ?>
    </select></label>
    <?php else: ?>
    <label>Borrower<input value="<?= e($ownBorrower['name'] . ' (' . $ownBorrower['id_number'] . ')') ?>" readonly></label>
    <?php endif; ?>
    <label>Quantity<input type="number" name="qty" min="1" max="<?= $isAdmin ? (int)$equipment['available_qty'] : min((int)$equipment['available_qty'], (int)$studentRules['max_items_per_request']) ?>" value="<?= e($qtyValue) ?>" required></label>
    <label>Date borrowed<input type="date" value="<?= e($today) ?>" readonly></label>
    <label>Due date<input type="date" name="due_date" min="<?= e($today) ?>" value="<?= e($dueValue) ?>" required></label>
    <label class="wide">Purpose / notes<input name="remarks" maxlength="255" value="<?= e($remarksValue) ?>" placeholder="Optional"></label>
    <div class="actions"><button class="btn">Confirm Borrow</button><a class="btn ghost" href="<?= e($cancelUrl) ?>">Cancel</a></div>
  </form>
  <?php else: ?>
  <p class="muted"><?php if ((int)$equipment['available_qty'] < 1): ?>This equipment is not currently available.<?php elseif ($isAdmin && !$borrowers): ?>No borrowers are available to select.<?php else: ?>Your borrower profile could not be found.<?php endif; ?></p>
  <a class="btn ghost" href="<?= e($cancelUrl) ?>">Cancel</a>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php include $appRoot . '/includes/footer.php';
