<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php'; require_once $appRoot . '/includes/password_reset.php'; require_login();
if (!is_admin()) { http_response_code(403); exit('Not allowed'); }
$title = 'Users';
$adminError = '';
$adminValues = ['full_name' => '', 'username' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['action'] ?? '';
    if ($a === 'add_admin') {
        $adminValues['full_name'] = isset($_POST['full_name']) && is_string($_POST['full_name']) ? trim($_POST['full_name']) : '';
        $adminValues['username'] = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $confirm = isset($_POST['confirm']) && is_string($_POST['confirm']) ? $_POST['confirm'] : '';
        $role = isset($_POST['role']) && is_string($_POST['role']) ? $_POST['role'] : '';

        if ($adminValues['full_name'] === '') $adminError = 'Full name is required.';
        elseif (strlen($adminValues['full_name']) > 100) $adminError = 'Full name must be 100 characters or fewer.';
        elseif (!preg_match('/^[A-Za-z0-9_]{4,30}$/', $adminValues['username'])) $adminError = 'Username must be 4-30 characters using only letters, numbers, and underscores.';
        elseif (!password_meets_policy('admin', $password)) $adminError = password_policy_message('admin');
        elseif ($password !== $confirm) $adminError = 'The passwords do not match.';
        elseif ($role !== 'admin') $adminError = 'Select a valid role.';
        else {
            try {
                $s = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username=?');
                $s->execute([$adminValues['username']]);
                if ($s->fetchColumn() > 0) {
                    $adminError = 'That username is already taken. Choose another.';
                } else {
                    $s = $pdo->prepare('INSERT INTO users (username,password,full_name,role,active,must_change_password) VALUES (?,?,?,?,1,0)');
                    $s->execute([$adminValues['username'], password_hash($password, PASSWORD_DEFAULT), $adminValues['full_name'], $role]);
                    flash('Admin account created.');
                    redirect('users.php');
                }
            } catch (PDOException $ex) {
                $adminError = $ex->getCode() === '23000'
                    ? 'That username is already taken. Choose another.'
                    : 'The admin account could not be created. Please try again.';
            }
        }
    } elseif ($a === 'toggle') {
        $targetId = isset($_POST['id']) ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : false;
        if ($targetId === false || $targetId < 1) {
            flash('Choose a valid user account.', 'err');
        } elseif ((int)$targetId === (int)$_SESSION['uid']) {
            flash('You cannot disable your own account.', 'err');
        } else {
            $toggle = $pdo->prepare('UPDATE users SET active=1-active WHERE id=?');
            $toggle->execute([(int)$targetId]);
            flash($toggle->rowCount() === 1 ? 'Account status changed.' : 'User account not found.', $toggle->rowCount() === 1 ? 'ok' : 'err');
        }
    } elseif ($a === 'reset') {
        $targetId = isset($_POST['id']) ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : false;
        $newPassword = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        if ($targetId === false || $targetId < 1) {
            flash('Choose a valid user account.', 'err');
        } elseif (!password_meets_policy('admin', $newPassword)) {
            flash(password_policy_message('admin'), 'err');
        } else {
            $reset = $pdo->prepare('UPDATE users SET password=? WHERE id=?');
            $reset->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int)$targetId]);
            flash($reset->rowCount() === 1 ? 'Password reset.' : 'User account not found.', $reset->rowCount() === 1 ? 'ok' : 'err');
        }
    }
    if ($a !== 'add_admin' || $adminError === '') redirect('users.php');
}
$rows = $pdo->query("SELECT u.id, u.full_name, u.username, u.role, u.active, b.id_number, b.grade_section
                     FROM users u LEFT JOIN borrowers b ON b.id=u.borrower_id ORDER BY u.role, u.full_name")->fetchAll();
include $appRoot . '/includes/header.php'; ?>
<h2>User accounts <a class="btn sm" href="#add-admin">Add Admin</a></h2>
<section class="form-card" id="add-admin"><h3>Add an admin</h3>
<?php if ($adminError): ?><div class="alert err"><?= e($adminError) ?></div><?php endif; ?>
<form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="add_admin">
  <label>Full name<input name="full_name" maxlength="100" required value="<?= e($adminValues['full_name']) ?>"></label>
  <label>Username<input name="username" minlength="4" maxlength="30" pattern="[A-Za-z0-9_]+" required value="<?= e($adminValues['username']) ?>"></label>
  <label>Password (12+ characters, uppercase, lowercase, a number, and a symbol)<input type="password" name="password" minlength="<?= ADMIN_PASSWORD_MIN_LENGTH ?>" required></label>
  <label>Confirm password<input type="password" name="confirm" minlength="<?= ADMIN_PASSWORD_MIN_LENGTH ?>" required></label>
  <label>Role<select name="role" required><option value="admin">Admin</option></select></label>
  <div class="actions"><button class="btn">Create Admin Account</button><a class="btn ghost" href="users.php">Cancel</a></div>
</form></section>

<table><tr><th>Name</th><th>Username</th><th>Role</th><th>Student ID</th><th>Grade / Section</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($rows as $r): ?><tr>
  <td><?= e($r['full_name']) ?></td><td><?= e($r['username']) ?></td>
  <td><span class="tag <?= $r['role']==='admin' ? 'amber' : 'green' ?>"><?= ucfirst($r['role']) ?></span></td>
  <td><?= e($r['id_number'] ?? '-') ?></td><td><?= e($r['grade_section'] ?? '-') ?></td>
  <td><?= $r['active'] ? 'Active' : '<span class="tag red">Disabled</span>' ?></td>
  <td class="row-actions">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $r['id'] ?>">
      <button class="link"><?= $r['active'] ? 'Disable' : 'Enable' ?></button></form>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= $r['id'] ?>">
      <input type="password" name="password" placeholder="New password (12+ chars)" minlength="<?= ADMIN_PASSWORD_MIN_LENGTH ?>" required style="width:130px"><button class="link">Reset</button></form>
  </td></tr>
<?php endforeach; ?></table>
<?php include $appRoot . '/includes/footer.php';
