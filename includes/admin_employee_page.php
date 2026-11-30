<?php
$employeeTypes = [
    'instructor' => [
        'table' => 'instructors',
        'title' => 'Instructors',
        'department_column' => 'department',
        'department_label' => 'Department',
        'has_position' => false,
        'has_registration' => true,
    ],
    'staff' => [
        'table' => 'staff',
        'title' => 'Staff',
        'department_column' => 'office_department',
        'department_label' => 'Office / Department',
        'has_position' => true,
        'has_registration' => true,
    ],
];
if (!isset($employeeTypes[$managedBorrowerType])) {
    http_response_code(500);
    exit('Borrower type is not configured.');
}
$config = $employeeTypes[$managedBorrowerType];
$table = $config['table'];
$departmentColumn = $config['department_column'];
$title = $config['title'];
$accountLabel = $managedBorrowerType === 'staff' ? 'Staff' : 'Instructor';
$directoryUrl = $managedBorrowerType === 'staff' ? 'staff.php' : 'instructors.php';
$error = '';
$editSource = $_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'edit')
    ? ($_POST['id'] ?? null)
    : ($_GET['edit'] ?? null);
$editId = $editSource !== null ? filter_var($editSource, FILTER_VALIDATE_INT) : false;
$edit = null;
if ($editId !== false && $editId > 0) {
    $findEdit = $pdo->prepare("SELECT * FROM {$table} WHERE id=?");
    $findEdit->execute([(int)$editId]);
    $edit = $findEdit->fetch() ?: null;
}
$values = [
    'employee_id' => $edit['employee_id'] ?? '',
    'full_name' => $edit['full_name'] ?? '',
    'department' => $edit[$departmentColumn] ?? '',
    'position' => $config['has_position'] ? ($edit['position'] ?? '') : '',
    'email' => $edit['email'] ?? '',
    'birthday' => $edit['birthday'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    if (in_array($action, ['add', 'edit'], true)) {
        foreach (array_keys($values) as $key) {
            $values[$key] = isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
        }
        $employeeId = $values['employee_id'];
        $fullName = $values['full_name'];
        $department = $values['department'];
        $position = $values['position'];
        $email = $values['email'];
        $birthday = $values['birthday'];
        $initialPassword = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

        if ($employeeId === '' || strlen($employeeId) > 50 || $fullName === '' || strlen($fullName) > 100) {
            $error = 'Employee ID and full name are required and must fit their field limits.';
        } elseif ($department === '' || strlen($department) > 100 || ($config['has_position'] && ($position === '' || strlen($position) > 100))) {
            $error = 'Enter a valid department' . ($config['has_position'] ? ' and position' : '') . ' (100 characters or fewer).';
        } elseif (strlen($email) > 150 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $error = 'Enter a valid email address (150 characters or fewer).';
        } elseif (($action === 'add' || $birthday !== '') && !valid_birthday($birthday)) {
            $error = 'Enter a valid birthday that is not in the future.';
        } elseif ($action === 'add' && !password_meets_policy($managedBorrowerType, $initialPassword, INITIAL_BORROWER_PASSWORD_MIN_LENGTH)) {
            $error = password_policy_message($managedBorrowerType, INITIAL_BORROWER_PASSWORD_MIN_LENGTH);
        } elseif ($action === 'add' && $initialPassword !== $confirmPassword) {
            $error = 'The passwords do not match.';
        } elseif ($action === 'edit' && (!$edit || $editId === false)) {
            $error = 'Choose a valid account.';
        } else {
            try {
                if ($action === 'add') {
                    if ($config['has_position']) {
                        $save = $pdo->prepare(
                            "INSERT INTO staff
                             (employee_id, full_name, office_department, position, email, password_hash,
                              status, approved_by, approved_at, birthday, must_change_password)
                             VALUES (?, ?, ?, ?, ?, ?, 'active', ?, NOW(), ?, 1)"
                        );
                        $save->execute([
                            $employeeId,
                            $fullName,
                            $department,
                            $position,
                            $email ?: null,
                            password_hash($initialPassword, PASSWORD_DEFAULT),
                            (int)$_SESSION['admin_id'],
                            $birthday,
                        ]);
                    } else {
                        $save = $pdo->prepare(
                            "INSERT INTO instructors
                             (employee_id, full_name, department, email, password_hash, status, approved_by, approved_at,
                              birthday, must_change_password)
                             VALUES (?, ?, ?, ?, ?, 'active', ?, NOW(), ?, 1)"
                        );
                        $save->execute([
                            $employeeId,
                            $fullName,
                            $department,
                            $email ?: null,
                            password_hash($initialPassword, PASSWORD_DEFAULT),
                            (int)$_SESSION['admin_id'],
                            $birthday,
                        ]);
                    }
                    flash($accountLabel . ' account created.');
                } else {
                    if ($config['has_position']) {
                        $save = $pdo->prepare(
                            'UPDATE staff SET employee_id=?, full_name=?, office_department=?, position=?, email=?, birthday=? WHERE id=?'
                        );
                        $save->execute([$employeeId, $fullName, $department, $position, $email ?: null, $birthday !== '' ? $birthday : null, (int)$editId]);
                    } else {
                        $save = $pdo->prepare(
                            'UPDATE instructors SET employee_id=?, full_name=?, department=?, email=?, birthday=? WHERE id=?'
                        );
                        $save->execute([$employeeId, $fullName, $department, $email ?: null, $birthday !== '' ? $birthday : null, (int)$editId]);
                    }
                    flash($accountLabel . ' account updated.');
                }
                redirect($managedBorrowerType === 'instructor' ? 'instructors.php' : 'staff.php');
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000') {
                    $error = $config['has_registration']
                        ? 'That employee ID or email address is already in use.'
                        : 'That employee ID is already in use.';
                } else {
                    error_log('EquipTrack admin ' . $managedBorrowerType . ' save failed: ' . $exception->getMessage());
                    $error = 'The account could not be saved. Check the database and try again.';
                }
            }
        }
    } elseif (in_array($action, ['approve', 'reject', 'delete'], true)) {
        $id = isset($_POST['id']) ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : false;
        if ($id === false || $id < 1) {
            flash('Choose a valid pending registration.', 'err');
        } elseif ($action === 'approve') {
            $approve = $pdo->prepare(
                "UPDATE {$table} SET status='active', approved_by=?, approved_at=NOW(), rejection_reason=NULL
                 WHERE id=? AND status='pending'"
            );
            $approve->execute([(int)$_SESSION['admin_id'], (int)$id]);
            flash($approve->rowCount() === 1 ? $accountLabel . ' account approved.' : 'This registration is no longer pending.', $approve->rowCount() === 1 ? 'ok' : 'err');
        } elseif ($action === 'reject') {
            $reason = isset($_POST['reason']) && is_string($_POST['reason']) ? trim($_POST['reason']) : '';
            if (strlen($reason) > 255) {
                flash('Rejection reason must be 255 characters or fewer.', 'err');
            } else {
                $reject = $pdo->prepare(
                    "UPDATE {$table} SET status='rejected', rejection_reason=?
                     WHERE id=? AND status='pending'"
                );
                $reject->execute([$reason !== '' ? $reason : null, (int)$id]);
                flash($reject->rowCount() === 1 ? $accountLabel . ' registration rejected.' : 'This registration is no longer pending.', $reject->rowCount() === 1 ? 'ok' : 'err');
            }
        } else {
            $delete = $pdo->prepare("DELETE FROM {$table} WHERE id=? AND status='pending'");
            $delete->execute([(int)$id]);
            flash($delete->rowCount() === 1 ? 'Pending registration deleted.' : 'This registration is no longer pending.', $delete->rowCount() === 1 ? 'ok' : 'err');
        }
        redirect($directoryUrl . '?status=pending');
    } elseif ($action === 'toggle' || $action === 'reset') {
        $id = isset($_POST['id']) ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : false;
        if ($id === false || $id < 1) {
            flash('Choose a valid account.', 'err');
        } elseif ($action === 'toggle') {
            $toggleSql = $config['has_registration']
                ? "UPDATE {$table} SET status=IF(status='active','inactive','active') WHERE id=? AND status IN ('active','inactive')"
                : "UPDATE {$table} SET status=IF(status='active','inactive','active') WHERE id=?";
            $toggle = $pdo->prepare($toggleSql);
            $toggle->execute([(int)$id]);
            flash($toggle->rowCount() === 1 ? 'Account status updated.' : 'Account not found.', $toggle->rowCount() === 1 ? 'ok' : 'err');
        } else {
            $newPassword = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
            if (!password_meets_policy($managedBorrowerType, $newPassword)) {
                flash(password_policy_message($managedBorrowerType), 'err');
            } else {
                $reset = $pdo->prepare("UPDATE {$table} SET password_hash=? WHERE id=?");
                $reset->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int)$id]);
                flash($reset->rowCount() === 1 ? 'Password reset.' : 'Account not found.', $reset->rowCount() === 1 ? 'ok' : 'err');
            }
        }
        redirect($managedBorrowerType === 'instructor' ? 'instructors.php' : 'staff.php');
    } else {
        $error = 'Choose a valid account action.';
    }
}

$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$statusFilter = '';
if ($config['has_registration'] && isset($_GET['status']) && is_string($_GET['status'])) {
    $validStatuses = ['pending', 'active', 'inactive', 'rejected'];
    if (in_array($_GET['status'], $validStatuses, true)) $statusFilter = $_GET['status'];
}
$registrationColumns = $config['has_registration']
    ? 'registered_at, rejection_reason'
    : 'NULL AS registered_at, NULL AS rejection_reason';
$query = $pdo->prepare(
    "SELECT id, employee_id, full_name, {$departmentColumn} AS department,
            " . ($config['has_position'] ? 'position' : "'' AS position") . ",
            email, status, {$registrationColumns}
     FROM {$table}
     WHERE (employee_id LIKE ? OR full_name LIKE ? OR {$departmentColumn} LIKE ? OR email LIKE ?)"
        . ($statusFilter !== '' ? ' AND status=?' : '') . "
     ORDER BY full_name"
);
$like = '%' . $search . '%';
$queryParams = [$like, $like, $like, $like];
if ($statusFilter !== '') $queryParams[] = $statusFilter;
$query->execute($queryParams);
$accounts = $query->fetchAll();
$pendingRegistrationCount = $config['has_registration']
    ? (int)$pdo->query("SELECT COUNT(*) FROM {$table} WHERE status='pending'")->fetchColumn()
    : 0;
include __DIR__ . '/admin_header.php';
?>
<?php if ($error): ?><div class="alert err admin-form-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($config['has_registration']): ?>
<section>
  <div class="admin-section-title">
    <h2><?= e($title) ?> Approvals <span class="admin-nav-badge"><?= $pendingRegistrationCount ?></span></h2>
    <a class="btn sm <?= $statusFilter === 'pending' ? '' : 'ghost' ?>" href="<?= e($directoryUrl) ?>?status=pending">Pending Approvals</a>
  </div>
</section>
<?php endif; ?>
<section>
  <h2><?= $edit ? 'Edit Account' : 'Add Account' ?></h2>
  <form method="post" class="grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <label>Employee ID<input name="employee_id" maxlength="50" required value="<?= e($values['employee_id']) ?>"></label>
    <label>Full Name<input name="full_name" maxlength="100" required value="<?= e($values['full_name']) ?>"></label>
    <label><?= e($config['department_label']) ?><input name="department" maxlength="100" required value="<?= e($values['department']) ?>"></label>
    <?php if ($config['has_position']): ?><label>Position<input name="position" maxlength="100" required value="<?= e($values['position']) ?>"></label><?php endif; ?>
    <label>Email (Optional)<input type="email" name="email" maxlength="150" value="<?= e($values['email']) ?>"></label>
    <label>Birthday<input type="date" name="birthday" <?= !$edit ? 'required' : '' ?> value="<?= e($values['birthday']) ?>"></label>
    <?php if (!$edit): ?>
    <label>Initial Password (8+ Characters, Uppercase, Lowercase, and a Number)
      <input type="password" name="password" minlength="<?= INITIAL_BORROWER_PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password">
    </label>
    <label>Confirm Initial Password
      <input type="password" name="confirm_password" minlength="<?= INITIAL_BORROWER_PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password">
    </label>
    <p class="muted">The User Must Change This Password at First Sign-In.</p>
    <?php endif; ?>
    <div class="actions"><button class="btn"><?= $edit ? 'Save Changes' : 'Create Account' ?></button>
      <?php if ($edit): ?><a class="btn ghost" href="<?= e($managedBorrowerType === 'instructor' ? 'instructors.php' : 'staff.php') ?>">Cancel</a><?php endif; ?></div>
  </form>
</section>
<section>
  <div class="admin-section-title"><h2><?= e($title) ?> Directory</h2></div>
  <form method="get" class="search"><input name="q" placeholder="Search ID, Name, Department, or Email" value="<?= e($search) ?>">
    <?php if ($config['has_registration']): ?><select name="status" aria-label="Filter by status">
      <option value="">All Statuses</option>
      <?php foreach (['pending' => 'Pending', 'active' => 'Active', 'inactive' => 'Inactive', 'rejected' => 'Rejected'] as $statusValue => $statusLabel): ?>
      <option value="<?= e($statusValue) ?>" <?= $statusFilter === $statusValue ? 'selected' : '' ?>><?= e($statusLabel) ?></option>
      <?php endforeach; ?>
    </select><?php endif; ?>
    <button class="btn">Search / Filter</button></form>
  <div class="admin-table-wrap"><table>
    <tr><th>Employee ID</th><th>Name</th><th>Department</th><?php if ($config['has_position']): ?><th>Position</th><?php endif; ?><th>Email</th>
      <?php if ($config['has_registration']): ?><th>Registered</th><?php endif; ?><th>Status</th><th>Actions</th></tr>
    <?php foreach ($accounts as $account): ?><tr>
      <td><?= e($account['employee_id']) ?></td><td><?= e($account['full_name']) ?></td>
      <td><?= e($account['department']) ?></td><?php if ($config['has_position']): ?><td><?= e($account['position']) ?></td><?php endif; ?>
      <td><?= e($account['email'] ?: '-') ?></td>
      <?php if ($config['has_registration']): ?><td><?= e($account['registered_at'] ?: '-') ?></td><?php endif; ?>
      <td><span class="tag <?= $account['status'] === 'active' ? 'green' : (in_array($account['status'], ['pending'], true) ? 'amber' : 'red') ?>"><?= e(ucfirst($account['status'])) ?></span>
        <?php if ($config['has_registration'] && $account['rejection_reason']): ?><br><small class="muted"><?= e($account['rejection_reason']) ?></small><?php endif; ?>
      </td>
      <td class="row-actions"><a href="?edit=<?= (int)$account['id'] ?>">Edit</a>
        <?php if ($config['has_registration'] && $account['status'] === 'pending'): ?>
        <form method="post" class="admin-inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
          <button class="link">Approve</button></form>
        <form method="post" class="admin-inline-form" onsubmit="return confirm('Reject this pending registration?')">
          <?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
          <input name="reason" maxlength="255" placeholder="Optional rejection reason"><button class="link">Reject</button>
        </form>
        <form method="post" class="admin-inline-form" onsubmit="return confirm('Delete this pending registration?')">
          <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
          <button class="link">Delete</button>
        </form>
        <?php elseif (!$config['has_registration'] || in_array($account['status'], ['active', 'inactive'], true)): ?>
        <form method="post" class="admin-inline-form" onsubmit="return confirm('Change this account status?')">
          <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
          <button class="link"><?= $account['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
        </form>
        <?php endif; ?>
        <form method="post" class="admin-inline-form">
          <?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
          <input type="password" name="password" minlength="<?= PASSWORD_MIN_LENGTH ?>" placeholder="New Password (6+ Characters)" required><button class="link">Reset Password</button>
        </form>
      </td>
    </tr><?php endforeach; if (!$accounts): ?><tr><td colspan="<?= ($config['has_position'] ? 7 : 6) + ($config['has_registration'] ? 1 : 0) ?>" class="muted">No Accounts Found.</td></tr><?php endif; ?>
  </table></div>
</section>
<?php include __DIR__ . '/admin_footer.php'; ?>
