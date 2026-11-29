<?php
require_once __DIR__ . '/../includes/admin_auth.php';
$title = 'Account';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = isset($_POST['current_password']) && is_string($_POST['current_password']) ? $_POST['current_password'] : '';
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $confirm = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
    $find = $pdo->prepare('SELECT password_hash FROM admins WHERE id=?');
    $find->execute([(int)$_SESSION['admin_id']]);
    $hash = $find->fetchColumn();
    if (!$hash || !password_verify($current, $hash)) {
        $error = 'Current password is incorrect.';
    } elseif (!password_meets_policy('admin', $password)) {
        $error = password_policy_message('admin');
    } elseif ($password !== $confirm) {
        $error = 'The new passwords do not match.';
    } else {
        $update = $pdo->prepare('UPDATE admins SET password_hash=?, must_change_password=0 WHERE id=?');
        $update->execute([password_hash($password, PASSWORD_DEFAULT), (int)$_SESSION['admin_id']]);
        $_SESSION['must_change_password'] = 0;
        session_regenerate_id(true);
        flash('Password changed successfully.');
        redirect(rtrim(BASE_URL, '/') . '/admin/dashboard.php');
    }
}

include __DIR__ . '/../includes/admin_header.php';
?>
<?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="form-card">
  <h2>Change admin password</h2>
  <form method="post" class="grid">
    <?= csrf_field() ?>
    <label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>
    <label>New password (12+ characters, uppercase, lowercase, a number, and a symbol)<input type="password" name="password" minlength="<?= ADMIN_PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password"></label>
      <label>Confirm new password<input type="password" name="confirm_password" minlength="<?= ADMIN_PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password"></label>
    <div class="actions"><button class="btn">Change password</button></div>
  </form>
</section>
<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
