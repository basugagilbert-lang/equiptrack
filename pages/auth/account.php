<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php'; require_once $appRoot . '/includes/password_reset.php'; require_login(); $title = 'My Account';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = isset($_POST['current']) && is_string($_POST['current']) ? $_POST['current'] : '';
    $newPassword = isset($_POST['new']) && is_string($_POST['new']) ? $_POST['new'] : '';
    $confirm = isset($_POST['confirm']) && is_string($_POST['confirm']) ? $_POST['confirm'] : '';
    $s = $pdo->prepare('SELECT password FROM users WHERE id=?');
    $s->execute([(int)$_SESSION['uid']]);
    $hash = $s->fetchColumn();
    if (!$hash || !password_verify($current, $hash)) {
        flash('Current password is wrong.', 'err');
    } elseif (!password_meets_policy('student', $newPassword)) {
        flash(password_policy_message('student'), 'err');
    } elseif ($newPassword !== $confirm) {
        flash('The new passwords do not match.', 'err');
    } else {
        $pdo->prepare('UPDATE users SET password=?, must_change_password=0 WHERE id=?')
            ->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int)$_SESSION['uid']]);
        $_SESSION['must_change_password'] = 0;
        flash('Password changed.');
    }
    redirect('account.php');
}
include $appRoot . '/includes/header.php'; ?>
<h2>My Account</h2>
<section class="form-card"><h3>Change Password</h3>
<form method="post" class="grid"><?= csrf_field() ?>
  <label>Current Password<input type="password" name="current" required></label>
  <label>New Password (6+ Characters, Uppercase, Lowercase, and a Number)<input type="password" name="new" minlength="<?= PASSWORD_MIN_LENGTH ?>" required></label>
  <label>Confirm New Password<input type="password" name="confirm" minlength="<?= PASSWORD_MIN_LENGTH ?>" required></label>
  <div class="actions"><button class="btn">Save Password</button></div>
</form></section>
<?php include $appRoot . '/includes/footer.php';
