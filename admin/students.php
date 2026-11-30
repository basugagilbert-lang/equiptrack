<?php
require_once __DIR__ . '/../includes/admin_auth.php';
$title = 'Students';
$error = '';
$editSource = $_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'edit')
    ? ($_POST['id'] ?? null)
    : ($_GET['edit'] ?? null);
$editId = $editSource !== null ? filter_var($editSource, FILTER_VALIDATE_INT) : false;
$edit = null;
if ($editId !== false && $editId > 0) {
    $findEdit = $pdo->prepare(
        "SELECT b.*, u.id AS account_id, u.username, u.email
         FROM borrowers b LEFT JOIN users u ON u.borrower_id=b.id AND u.role='student'
         WHERE b.id=? AND b.type='Student'"
    );
    $findEdit->execute([$editId]);
    $edit = $findEdit->fetch() ?: null;
}
$values = [
    'id_number' => $edit['id_number'] ?? '',
    'name' => $edit['name'] ?? '',
    'grade_section' => $edit['grade_section'] ?? '',
    'contact' => $edit['contact'] ?? '',
    'birthday' => $edit['birthday'] ?? '',
    'username' => '',
    'email' => $edit['email'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    if (in_array($action, ['add', 'edit'], true)) {
        foreach (array_keys($values) as $key) {
            $values[$key] = isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
        }
        $name = $values['name'];
        $idNumber = $values['id_number'];
        $grade = $values['grade_section'];
        $contact = $values['contact'];
        $email = $values['email'];
        $birthday = $values['birthday'];
        $initialPassword = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

        if ($idNumber === '' || strlen($idNumber) > 30 || $name === '' || strlen($name) > 100) {
            $error = 'Student ID and full name are required and must fit their field limits.';
        } elseif (strlen($grade) > 50 || strlen($contact) > 50) {
            $error = 'Course/section and contact must be 50 characters or fewer.';
        } elseif (($action === 'add' || !empty($edit['account_id'])) && (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $error = 'Enter a valid email address for the student account.';
        } elseif ($action === 'add' && !preg_match('/^[A-Za-z0-9_]{4,30}$/', $values['username'])) {
            $error = 'Username must be 4-30 characters using letters, numbers, and underscores.';
        } elseif (($action === 'add' || $birthday !== '') && !valid_birthday($birthday)) {
            $error = 'Enter a valid birthday that is not in the future.';
        } elseif ($action === 'add' && !password_meets_policy('student', $initialPassword, INITIAL_BORROWER_PASSWORD_MIN_LENGTH)) {
            $error = password_policy_message('student', INITIAL_BORROWER_PASSWORD_MIN_LENGTH);
        } elseif ($action === 'add' && $initialPassword !== $confirmPassword) {
            $error = 'The passwords do not match.';
        } elseif ($action === 'edit' && (!$edit || $editId === false)) {
            $error = 'Choose a valid student record.';
        } else {
            try {
                if ($action === 'add') {
                    $pdo->beginTransaction();
                    $addBorrower = $pdo->prepare(
                        "INSERT INTO borrowers (id_number, name, type, grade_section, contact, birthday) VALUES (?, ?, 'Student', ?, ?, ?)"
                    );
                    $addBorrower->execute([$idNumber, $name, $grade !== '' ? $grade : null, $contact !== '' ? $contact : null, $birthday]);
                    $borrowerId = (int)$pdo->lastInsertId();
                    $addUser = $pdo->prepare(
                        "INSERT INTO users (username, password, full_name, role, borrower_id, email, active, must_change_password) VALUES (?, ?, ?, 'student', ?, ?, 1, 1)"
                    );
                    $addUser->execute([
                        $values['username'],
                        password_hash($initialPassword, PASSWORD_DEFAULT),
                        $name,
                        $borrowerId,
                        $email,
                    ]);
                    $pdo->commit();
                    flash('Student and sign-in account created.');
                } else {
                    $pdo->beginTransaction();
                    $updateBorrower = $pdo->prepare(
                        "UPDATE borrowers SET id_number=?, name=?, grade_section=?, contact=?, birthday=? WHERE id=? AND type='Student'"
                    );
                    $updateBorrower->execute([
                        $idNumber,
                        $name,
                        $grade !== '' ? $grade : null,
                        $contact !== '' ? $contact : null,
                        $birthday !== '' ? $birthday : null,
                        $editId,
                    ]);
                    if ($updateBorrower->rowCount() < 1) {
                        $exists = $pdo->prepare("SELECT id FROM borrowers WHERE id=? AND type='Student'");
                        $exists->execute([$editId]);
                        if (!$exists->fetchColumn()) throw new RuntimeException('Student record not found.');
                    }
                    $updateName = $pdo->prepare("UPDATE users SET full_name=? WHERE borrower_id=? AND role='student'");
                    $updateName->execute([$name, $editId]);
                    if (!empty($edit['account_id'])) {
                        $updateEmail = $pdo->prepare("UPDATE users SET email=? WHERE id=? AND role='student'");
                        $updateEmail->execute([$email, (int)$edit['account_id']]);
                    }
                    $pdo->commit();
                    flash('Student details updated.');
                }
                redirect('students.php');
            } catch (RuntimeException $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $exception->getMessage();
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ($exception->getCode() === '23000') {
                    $error = 'That student ID or username is already in use.';
                } else {
                    error_log('EquipTrack admin student save failed: ' . $exception->getMessage());
                    $error = 'Student details could not be saved. Check the database and try again.';
                }
            }
        }
    } elseif ($action === 'toggle' || $action === 'reset') {
        $accountId = isset($_POST['account_id']) ? filter_var($_POST['account_id'], FILTER_VALIDATE_INT) : false;
        if ($accountId === false || $accountId < 1) {
            flash('Choose a valid student account.', 'err');
        } elseif ($action === 'toggle') {
            $toggle = $pdo->prepare("UPDATE users SET active=1-active WHERE id=? AND role='student'");
            $toggle->execute([$accountId]);
            flash($toggle->rowCount() === 1 ? 'Student account status updated.' : 'Student account not found.', $toggle->rowCount() === 1 ? 'ok' : 'err');
        } else {
            $newPassword = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
            if (!password_meets_policy('student', $newPassword)) {
                flash(password_policy_message('student'), 'err');
            } else {
                $reset = $pdo->prepare("UPDATE users SET password=? WHERE id=? AND role='student'");
                $reset->execute([password_hash($newPassword, PASSWORD_DEFAULT), $accountId]);
                flash($reset->rowCount() === 1 ? 'Student password reset.' : 'Student account not found.', $reset->rowCount() === 1 ? 'ok' : 'err');
            }
        }
        redirect('students.php');
    } else {
        $error = 'Choose a valid student action.';
    }
}

$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$rowsQuery = $pdo->prepare(
    "SELECT b.id, b.id_number, b.name, b.grade_section, b.contact,
           u.id AS account_id, u.username, u.email, u.active
     FROM borrowers b
     LEFT JOIN users u ON u.borrower_id=b.id AND u.role='student'
     WHERE b.type='Student' AND (b.name LIKE ? OR b.id_number LIKE ? OR u.username LIKE ?)
     ORDER BY b.name"
);
$like = '%' . $search . '%';
$rowsQuery->execute([$like, $like, $like]);
$students = $rowsQuery->fetchAll();
include __DIR__ . '/../includes/admin_header.php';
?>
<?php if ($error): ?><div class="alert err admin-form-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section>
  <h2><?= $edit ? 'Edit Student' : 'Add Student' ?></h2>
  <form method="post" class="grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <label>Student ID<input name="id_number" maxlength="30" required value="<?= e($values['id_number']) ?>"></label>
    <label>Full Name<input name="name" maxlength="100" required value="<?= e($values['name']) ?>"></label>
    <label>Course / Year or Section<input name="grade_section" maxlength="50" value="<?= e($values['grade_section']) ?>"></label>
    <label>Contact<input name="contact" maxlength="50" value="<?= e($values['contact']) ?>"></label>
    <label>Birthday<input type="date" name="birthday" <?= !$edit ? 'required' : '' ?> value="<?= e($values['birthday']) ?>"></label>
    <?php if (!$edit || !empty($edit['account_id'])): ?><label>Email address<input type="email" name="email" maxlength="150" <?= !$edit ? 'required' : '' ?> value="<?= e($values['email']) ?>"></label><?php endif; ?>
    <?php if (!$edit): ?>
    <label>Username<input name="username" minlength="4" maxlength="30" pattern="[A-Za-z0-9_]+" required value="<?= e($values['username']) ?>"></label>
    <label>Initial Password (8+ Characters, Uppercase, Lowercase, and a Number)
      <input type="password" name="password" minlength="<?= INITIAL_BORROWER_PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password">
    </label>
    <label>Confirm Initial Password
      <input type="password" name="confirm_password" minlength="<?= INITIAL_BORROWER_PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password">
    </label>
    <p class="muted">The Student Must Change This Password at First Sign-In.</p>
    <?php endif; ?>
    <div class="actions"><button class="btn"><?= $edit ? 'Save Student' : 'Create Student Account' ?></button>
      <?php if ($edit): ?><a class="btn ghost" href="students.php">Cancel</a><?php endif; ?></div>
  </form>
</section>
<section>
  <div class="admin-section-title"><h2>Student Accounts</h2></div>
  <form class="search" method="get"><input name="q" placeholder="Search Name, ID, or Username" value="<?= e($search) ?>"><button class="btn">Search</button></form>
  <div class="admin-table-wrap"><table>
    <tr><th>Student ID</th><th>Name</th><th>Course / Section</th><th>Contact</th><th>Username / Email</th><th>Status</th><th>Actions</th></tr>
    <?php foreach ($students as $student): ?><tr>
      <td><?= e($student['id_number']) ?></td><td><?= e($student['name']) ?></td>
      <td><?= e($student['grade_section'] ?? '-') ?></td><td><?= e($student['contact'] ?? '-') ?></td>
      <td><?= e($student['username'] ?? 'No Login Account') ?><br><small class="muted"><?= e($student['email'] ?? '') ?></small></td>
      <td><?php if ($student['account_id'] === null): ?><span class="tag grey">No Account</span>
        <?php else: ?><span class="tag <?= $student['active'] ? 'green' : 'red' ?>"><?= $student['active'] ? 'Active' : 'Disabled' ?></span><?php endif; ?></td>
      <td class="row-actions"><a href="?edit=<?= (int)$student['id'] ?>">Edit</a>
        <?php if ($student['account_id'] !== null): ?>
        <form method="post" class="admin-inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle">
          <input type="hidden" name="account_id" value="<?= (int)$student['account_id'] ?>"><button class="link"><?= $student['active'] ? 'Deactivate' : 'Activate' ?></button></form>
        <form method="post" class="admin-inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="reset">
          <input type="hidden" name="account_id" value="<?= (int)$student['account_id'] ?>"><input type="password" name="password" minlength="<?= PASSWORD_MIN_LENGTH ?>" placeholder="New Password (6+ Characters)" required>
          <button class="link">Reset Password</button></form>
        <?php endif; ?>
      </td>
    </tr><?php endforeach; if (!$students): ?><tr><td colspan="7" class="muted">No students found.</td></tr><?php endif; ?>
  </table></div>
</section>
<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
