<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php';
require_once $appRoot . '/includes/password_reset.php';
auth_security_cleanup();

$roles = [
    'student' => 'Student',
    'instructor' => 'Instructor',
    'staff' => 'Staff',
    'admin' => 'Admin',
];
$role = isset($_GET['role']) && is_string($_GET['role']) ? $_GET['role'] : ($_GET['login_type'] ?? 'student');
if (!is_string($role) || !isset($roles[$role])) $role = 'student';
$identifier = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedRole = isset($_POST['role']) && is_string($_POST['role']) ? $_POST['role'] : '';
    $role = isset($roles[$postedRole]) ? $postedRole : 'student';
    $identifier = isset($_POST['identifier']) && is_string($_POST['identifier']) ? trim($_POST['identifier']) : '';
    $email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
    try {
        request_password_reset($role, $identifier, $email);
    } catch (PDOException $exception) {
        error_log('EquipTrack password reset request could not be processed.');
    }
    flash('If the details match an account, a reset link has been sent.');
    redirect('forgot_password.php?role=' . rawurlencode($role));
}

$devLink = '';
if (MAIL_DEV_MODE && isset($_SESSION['password_reset_dev_link'])) {
    $devLink = (string)$_SESSION['password_reset_dev_link'];
    unset($_SESSION['password_reset_dev_link']);
}
$message = flash();
$labels = [
    'student' => 'Student ID',
    'instructor' => 'Employee ID',
    'staff' => 'Employee ID',
    'admin' => 'Admin username',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Forgot password | EquipTrack</title>
  <link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/style.css?v=<?= e(filemtime($appRoot . '/assets/style.css')) ?>">
</head>
<body class="login">
<main class="login-box wide">
  <h1>Forgot password?</h1>
  <p>Enter your account ID and registered email address.</p>
  <?php if ($message): ?><div class="alert <?= e($message[1]) ?>" role="status"><?= e($message[0]) ?></div><?php endif; ?>
  <?php if ($devLink !== ''): ?>
    <div class="alert warnbar" role="status">
      Development-only reset link:
      <a href="<?= e($devLink) ?>">Open password reset</a>
    </div>
  <?php endif; ?>
  <form method="post" class="grid">
    <?= csrf_field() ?>
    <label>Account type
      <select name="role" id="reset-role" required>
        <?php foreach ($roles as $value => $label): ?>
        <option value="<?= e($value) ?>" <?= $role === $value ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><span id="reset-id-label"><?= e($labels[$role]) ?></span>
      <input name="identifier" id="reset-identifier" maxlength="100" required autocomplete="username" value="<?= e($identifier) ?>">
    </label>
    <label>Registered email
      <input type="email" name="email" maxlength="150" required autocomplete="email" value="<?= e($email) ?>">
    </label>
    <div class="actions">
      <button class="btn">Send reset link</button>
      <a class="btn ghost" href="login.php?login_type=<?= e($role) ?>">Back to sign in</a>
    </div>
  </form>
</main>
<script>
document.addEventListener('DOMContentLoaded', () => {
const resetRole = document.getElementById('reset-role');
const resetLabel = document.getElementById('reset-id-label');
const resetInput = document.getElementById('reset-identifier');
const resetLabels = {student: 'Student ID', instructor: 'Employee ID', staff: 'Employee ID', admin: 'Admin username'};
if (!resetRole || !resetLabel || !resetInput) return;
resetRole.addEventListener('change', () => {
  resetLabel.textContent = resetLabels[resetRole.value];
  resetInput.autocomplete = resetRole.value === 'admin' ? 'username' : 'off';
});
});
</script>
<script src="<?= e(rtrim(BASE_URL, '/')) ?>/assets/theme.js" defer></script></body>
</html>
