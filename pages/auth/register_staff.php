<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php';
require_once $appRoot . '/includes/auth.php';
require_once $appRoot . '/includes/registration.php';

$result = handle_employee_registration('staff');
$error = $result['error'];
$values = $result['values'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Staff Registration | EquipTrack</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/style.css?v=<?= e(filemtime($appRoot . '/assets/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/auth.css?v=<?= e(filemtime($appRoot . '/assets/auth.css')) ?>">
</head>
<body class="login auth-page">
<div class="auth-layout">
<aside class="auth-side">
  <div class="auth-side-top"><a class="auth-home-link" href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Home</a><a class="auth-brandbar" href="index.php"><span class="auth-brandmark">E</span><span><strong>EquipTrack</strong><small>School equipment system</small></span></a></div>
  <div class="auth-side-copy"><span class="auth-kicker">STAFF REGISTRATION</span><h2>Create Your Account.</h2><p>Register to request school equipment and keep your borrowing details together.</p>
    <ol class="auth-benefits"><li><span>1</span>Browse Live Equipment Availability</li><li><span>2</span>Request Items and Track Approvals</li><li><span>3</span>See Due Dates and Borrowing History</li></ol>
  </div>
  <span class="auth-side-footer">&copy; <?= date('Y') ?> EquipTrack</span>
</aside>
<main class="auth-main">
<form method="post" class="login-box wide register-box auth-card" autocomplete="on" data-password-min-length="<?= PASSWORD_MIN_LENGTH ?>">
  <div class="auth-heading"><h1>Register</h1><p>Choose Your Role, Then Fill In Your Details.</p></div>
  <nav class="registration-roles" aria-label="Choose account role"><a href="register.php">Student</a><a href="register_instructor.php">Instructor</a><a class="active" href="register_staff.php">Staff</a></nav>
  <?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?= csrf_field() ?>
  <div class="honeypot" aria-hidden="true">
    <label>Leave this field empty<input name="website" tabindex="-1" autocomplete="off"></label>
  </div>
  <label>Employee ID
    <input name="employee_id" required maxlength="30" pattern="[A-Za-z0-9-]{1,30}"
      title="Use letters, numbers, and dashes only." value="<?= e($values['employee_id']) ?>">
  </label>
  <label>Full Name
    <input name="full_name" required maxlength="100" autocomplete="name" value="<?= e($values['full_name']) ?>">
  </label>
  <label>Office / Department
    <input name="department" required maxlength="100" value="<?= e($values['department']) ?>">
  </label>
  <label>Position
    <input name="position" required maxlength="100" value="<?= e($values['position']) ?>">
  </label>
  <label>Email address
    <input type="email" name="email" required maxlength="150" autocomplete="email" value="<?= e($values['email']) ?>">
  </label>
  <label>Phone Number (Optional)
    <input type="tel" name="phone" maxlength="20" autocomplete="tel" value="<?= e($values['phone']) ?>">
  </label>
  <label>Password (6+ Characters, Uppercase, Lowercase, and a Number)
    <span class="register-password"><input id="staff-password" type="password" name="password" required minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password">
      <button type="button" class="btn ghost password-toggle" data-password-toggle="staff-password" data-password-label="password" aria-label="Show password"><i class="bi bi-eye" aria-hidden="true"></i><span class="toggle-text">Show</span></button></span>
  </label>
  <label>Confirm Password
    <span class="register-password"><input id="staff-confirm" type="password" name="confirm_password" required minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password">
      <button type="button" class="btn ghost password-toggle" data-password-toggle="staff-confirm" data-password-label="confirm password" aria-label="Show confirm password"><i class="bi bi-eye" aria-hidden="true"></i><span class="toggle-text">Show</span></button></span>
  </label>
  <button class="btn auth-submit">Create Staff Account <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
  <small class="auth-bottom-link">Already Registered? <a href="login.php?login_type=staff">Log In as Staff</a></small>
</form>
</main></div>
<script src="assets/registration.js" defer></script>
<script src="<?= e(rtrim(BASE_URL, '/')) ?>/assets/theme.js" defer></script></body>
</html>
