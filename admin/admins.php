<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_super_admin();
require_once __DIR__ . '/../includes/admin_audit.php';
$title = 'Admin Accounts';
$error = '';
$values = ['username' => '', 'full_name' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    if ($action === 'create') {
        foreach (array_keys($values) as $key) {
            $values[$key] = isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
        }
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $confirm = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
        if (!preg_match('/^[A-Za-z0-9_]{4,30}$/', $values['username'])) {
            $error = 'Username must be 4-30 characters using letters, numbers, and underscores.';
        } elseif ($values['full_name'] === '' || strlen($values['full_name']) > 100) {
            $error = 'Full name is required and must be 100 characters or fewer.';
        } elseif (strlen($values['email']) > 150 || !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid recovery email address.';
        } elseif (!password_meets_policy('admin', $password)) {
            $error = password_policy_message('admin');
        } elseif ($password !== $confirm) {
            $error = 'The passwords do not match.';
        } else {
            try {
                $insert = $pdo->prepare(
                    "INSERT INTO admins (username, password_hash, full_name, email, role, must_change_password)
                     VALUES (?, ?, ?, ?, 'admin', 1)"
                );
                $insert->execute([
                    $values['username'],
                    password_hash($password, PASSWORD_DEFAULT),
                    $values['full_name'],
                    $values['email'],
                ]);
                admin_audit((int)$_SESSION['admin_id'], 'admin_created', (int)$pdo->lastInsertId(), 'Created admin account.');
                flash('Admin account created. The new admin must change the password at first sign-in.');
                redirect('admins.php');
            } catch (PDOException $exception) {
                $error = $exception->getCode() === '23000'
                    ? 'That admin username is already in use.'
                    : 'Admin account could not be created. Check the database and try again.';
            }
        }
    } elseif ($action === 'reset_2fa') {
        $targetId = isset($_POST['target_admin_id']) ? filter_var($_POST['target_admin_id'], FILTER_VALIDATE_INT) : false;
        $currentPassword = isset($_POST['current_password']) && is_string($_POST['current_password']) ? $_POST['current_password'] : '';
        $ownPassword = $pdo->prepare('SELECT password_hash FROM admins WHERE id=? AND active=1');
        $ownPassword->execute([(int)$_SESSION['admin_id']]);
        $ownHash = $ownPassword->fetchColumn();
        if ($targetId === false || $targetId < 1 || (int)$targetId === (int)$_SESSION['admin_id']) {
            $error = 'Choose another valid admin account.';
        } elseif (!$ownHash || !password_verify($currentPassword, $ownHash)) {
            $error = 'Your current password is incorrect.';
        } else {
            $target = $pdo->prepare('SELECT id FROM admins WHERE id=?');
            $target->execute([(int)$targetId]);
            if (!$target->fetchColumn()) {
                $error = 'Admin account not found.';
            } else {
                $pdo->beginTransaction();
                try {
                    $reset = $pdo->prepare(
                        'UPDATE admins SET two_factor_enabled=0, two_factor_secret=NULL, two_factor_enabled_at=NULL
                         WHERE id=?'
                    );
                    $reset->execute([(int)$targetId]);
                    $pdo->prepare('DELETE FROM admin_backup_codes WHERE admin_id=?')->execute([(int)$targetId]);
                    $pdo->prepare('DELETE FROM admin_trusted_devices WHERE admin_id=?')->execute([(int)$targetId]);
                    admin_audit(
                        (int)$_SESSION['admin_id'],
                        'two_factor_reset',
                        (int)$targetId,
                        'Super-admin reset; re-enrollment required.'
                    );
                    $pdo->commit();
                    flash('Two-factor authentication reset. The admin must enroll again.');
                    redirect('admins.php');
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $exception;
                }
            }
        }
    } else {
        $error = 'Choose a valid admin action.';
    }
}

$admins = $pdo->query(
    'SELECT id, username, full_name, email, role, active, two_factor_enabled, created_at
     FROM admins ORDER BY full_name'
)->fetchAll();
$audit = $pdo->query(
    'SELECT l.action, l.details, l.ip_address, l.created_at,
            actor.username AS actor_username, target.username AS target_username
     FROM admin_audit_log l
     LEFT JOIN admins actor ON actor.id=l.admin_id
     LEFT JOIN admins target ON target.id=l.target_admin_id
     ORDER BY l.id DESC LIMIT 100'
)->fetchAll();
include __DIR__ . '/../includes/admin_header.php';
?>
<?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
<section>
  <h2>Create Admin</h2>
  <form method="post" class="grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <label>Username<input name="username" minlength="4" maxlength="30" pattern="[A-Za-z0-9_]+" required value="<?= e($values['username']) ?>"></label>
    <label>Full Name<input name="full_name" maxlength="100" required value="<?= e($values['full_name']) ?>"></label>
    <label>Recovery email<input type="email" name="email" maxlength="150" required value="<?= e($values['email']) ?>"></label>
    <label>Password (12+ Characters, Uppercase, Lowercase, a Number, and a Symbol)<input type="password" name="password" minlength="<?= ADMIN_PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password"></label>
    <label>Confirm Password<input type="password" name="confirm_password" minlength="<?= ADMIN_PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password"></label>
    <div class="actions"><button class="btn">Create Admin</button></div>
  </form>
</section>
<section>
  <h2>Admin Accounts</h2>
  <div class="admin-table-wrap"><table>
    <tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>2FA</th><th>Created</th><th>Reset 2FA</th></tr>
    <?php foreach ($admins as $admin): ?><tr>
      <td><?= e($admin['full_name']) ?></td><td><?= e($admin['username']) ?></td><td><?= e($admin['email'] ?? '-') ?></td>
      <td><?= e($admin['role']) ?></td><td><?= (int)$admin['active'] ? 'Active' : 'Inactive' ?></td>
      <td><?= (int)$admin['two_factor_enabled'] ? 'Enabled' : 'Off' ?></td><td><?= e($admin['created_at']) ?></td>
      <td><?php if ((int)$admin['id'] !== (int)$_SESSION['admin_id']): ?>
        <form method="post" class="admin-inline-form" onsubmit="return confirm('Reset this admin’s 2FA and require re-enrollment?')">
          <?= csrf_field() ?><input type="hidden" name="action" value="reset_2fa">
          <input type="hidden" name="target_admin_id" value="<?= (int)$admin['id'] ?>">
          <input type="password" name="current_password" required autocomplete="current-password" placeholder="Your Password">
          <button class="link">Reset 2FA</button>
        </form>
      <?php else: ?>—<?php endif; ?></td>
    </tr><?php endforeach; ?>
  </table></div>
</section>
<section>
  <h2>Recent Admin Audit Events</h2>
  <div class="admin-table-wrap"><table>
    <tr><th>Time</th><th>Actor</th><th>Action</th><th>Target</th><th>Details</th><th>IP</th></tr>
    <?php foreach ($audit as $event): ?><tr>
      <td><?= e($event['created_at']) ?></td><td><?= e($event['actor_username'] ?? 'Deleted admin') ?></td>
      <td><?= e(ucwords(str_replace('_', ' ', (string)$event['action']))) ?></td><td><?= e($event['target_username'] ?? '-') ?></td>
      <td><?= e($event['details'] !== null ? ucwords((string)$event['details']) : '-') ?></td><td><?= e($event['ip_address']) ?></td>
    </tr><?php endforeach; if (!$audit): ?><tr><td colspan="6" class="muted">No audit events.</td></tr><?php endif; ?>
  </table></div>
</section>
<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
