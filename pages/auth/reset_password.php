<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php';
require_once $appRoot . '/includes/password_reset.php';
auth_security_cleanup();
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, private');

$token = isset($_GET['token']) && is_string($_GET['token']) ? $_GET['token'] : '';
$error = '';
$tokenValid = false;
$passwordType = null;
if (preg_match('/^[a-f0-9]{64}$/i', $token)) {
    $check = $pdo->prepare(
        'SELECT user_type FROM password_resets
         WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW() LIMIT 1'
    );
    $check->execute([hash('sha256', $token)]);
    $passwordType = $check->fetchColumn();
    $tokenValid = is_string($passwordType);
}
$passwordMinLength = $passwordType === 'admin' ? ADMIN_PASSWORD_MIN_LENGTH : PASSWORD_MIN_LENGTH;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $confirm = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
    if (!$tokenValid) {
        $error = 'This reset link is invalid or has expired. Request a new link.';
    } else {
        $typeQuery = $pdo->prepare(
            'SELECT user_type FROM password_resets
             WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW() LIMIT 1'
        );
        $typeQuery->execute([hash('sha256', $token)]);
        $type = $typeQuery->fetchColumn();
        $passwordMinLength = $type === 'admin' ? ADMIN_PASSWORD_MIN_LENGTH : PASSWORD_MIN_LENGTH;
        if (!is_string($type) || !password_meets_policy($type, $password)) {
            $error = password_policy_message(is_string($type) ? $type : '');
        } elseif ($password !== $confirm) {
            $error = 'The passwords do not match.';
        } else {
            try {
                if (!complete_password_reset($token, $password)) {
                    $tokenValid = false;
                    $error = 'This reset link is invalid or has expired. Request a new link.';
                } else {
                    flash('Password changed successfully. You can sign in now.');
                    redirect('index.php');
                }
            } catch (PDOException $exception) {
                error_log('EquipTrack password reset could not be completed.');
                $error = 'Password reset could not be completed. Request a new link or contact the administrator.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reset password | EquipTrack</title>
  <link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/style.css?v=<?= e(filemtime($appRoot . '/assets/style.css')) ?>">
</head>
<body class="login">
<main class="login-box wide">
  <h1>Reset password</h1>
  <?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if ($tokenValid): ?>
  <form method="post" class="grid" autocomplete="off">
    <?= csrf_field() ?>
    <label>New password
      <input type="password" id="new-password" name="password" minlength="<?= $passwordMinLength ?>" required autocomplete="new-password">
    </label>
    <meter id="password-meter" min="0" max="4" value="0">Password strength</meter>
    <small id="password-strength" class="muted" aria-live="polite">Use a long, unique password.</small>
    <label>Confirm new password
      <input type="password" name="confirm_password" minlength="<?= $passwordMinLength ?>" required autocomplete="new-password">
    </label>
    <div class="actions"><button class="btn">Save new password</button></div>
  </form>
  <?php else: ?>
    <p>This reset link is invalid or has expired. Request a new link.</p>
    <a class="btn" href="forgot_password.php">Request another link</a>
  <?php endif; ?>
</main>
<script>
document.addEventListener('DOMContentLoaded', () => {
const passwordField = document.getElementById('new-password');
const passwordMinLength = <?= (int)$passwordMinLength ?>;
if (passwordField) {
  const meter = document.getElementById('password-meter');
  const message = document.getElementById('password-strength');
  passwordField.addEventListener('input', () => {
    const value = passwordField.value;
    let score = 0;
    if (value.length >= passwordMinLength) score++;
    if (value.length >= passwordMinLength + 4) score++;
    if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score++;
    if (/\d/.test(value) && /[^A-Za-z0-9]/.test(value)) score++;
    meter.value = score;
    message.textContent = ['Very weak', 'Weak', 'Fair', 'Good', 'Strong'][score];
  });
}
});
</script>
<script src="<?= e(rtrim(BASE_URL, '/')) ?>/assets/theme.js" defer></script></body>
</html>
