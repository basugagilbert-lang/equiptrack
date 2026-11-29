<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php';
require_once $appRoot . '/includes/password_reset.php';

$error = '';
$created = false;
$fullName = '';
$username = '';
$setupKeyInput = '';
$expectedSetupKey = isset($deploymentConfig['first_admin_setup_key']) && is_string($deploymentConfig['first_admin_setup_key'])
    ? $deploymentConfig['first_admin_setup_key']
    : '';
$admins = $pdo->query('SELECT id, username, full_name, must_change_password FROM admins ORDER BY id')->fetchAll();
$isStarterAdmin = count($admins) === 1
    && $admins[0]['username'] === 'admin'
    && (int)$admins[0]['must_change_password'] === 1
    && in_array($admins[0]['full_name'], ['Property Custodian', 'System Administrator'], true);
$setupAvailable = count($admins) === 0 || $isStarterAdmin;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = isset($_POST['full_name']) && is_string($_POST['full_name']) ? trim($_POST['full_name']) : '';
    $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
    $setupKeyInput = isset($_POST['setup_key']) && is_string($_POST['setup_key']) ? $_POST['setup_key'] : '';

    if (!$setupAvailable) {
        $error = 'An administrator account already exists. Sign in or ask the current administrator for access.';
    } elseif (strlen($expectedSetupKey) < 32 || !hash_equals($expectedSetupKey, $setupKeyInput)) {
        $error = 'Enter the first-admin setup key from your private config/deployment.php file.';
    } elseif ($fullName === '' || strlen($fullName) > 100) {
        $error = 'Enter your name (up to 100 characters).';
    } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
        $error = 'Username must be 3-50 characters and use letters, numbers, dots, dashes, or underscores.';
    } elseif (!password_meets_policy('admin', $password)) {
        $error = password_policy_message('admin');
    } elseif (!hash_equals($password, $confirmPassword)) {
        $error = 'The passwords do not match.';
    } else {
        try {
            $pdo->beginTransaction();
            $existingAdmins = $pdo->query(
                'SELECT id, username, full_name, must_change_password FROM admins ORDER BY id FOR UPDATE'
            )->fetchAll();
            $canReplaceStarter = count($existingAdmins) === 1
                && $existingAdmins[0]['username'] === 'admin'
                && (int)$existingAdmins[0]['must_change_password'] === 1
                && in_array($existingAdmins[0]['full_name'], ['Property Custodian', 'System Administrator'], true);
            if (count($existingAdmins) > 0 && !$canReplaceStarter) {
                $pdo->rollBack();
                $setupAvailable = false;
                $error = 'An administrator account already exists. Sign in or ask the current administrator for access.';
            } elseif ($canReplaceStarter) {
                $update = $pdo->prepare(
                    "UPDATE admins SET username=?, password_hash=?, full_name=?, role='super_admin', active=1,
                        failed_attempts=0, locked_until=NULL, must_change_password=0 WHERE id=?"
                );
                $update->execute([
                    $username,
                    password_hash($password, PASSWORD_DEFAULT),
                    $fullName,
                    (int)$existingAdmins[0]['id'],
                ]);
                $pdo->commit();
                $setupAvailable = false;
                $created = true;
            } else {
                $insert = $pdo->prepare(
                    "INSERT INTO admins (username, password_hash, full_name, role, active, must_change_password)
                     VALUES (?, ?, ?, 'super_admin', 1, 0)"
                );
                $insert->execute([$username, password_hash($password, PASSWORD_DEFAULT), $fullName]);
                $pdo->commit();
                $setupAvailable = false;
                $created = true;
            }
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Could not create the administrator account. Check the database connection and try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>First Administrator Setup | EquipTrack</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/style.css?v=<?= e(filemtime($appRoot . '/assets/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/auth.css?v=<?= e(filemtime($appRoot . '/assets/auth.css')) ?>">
</head>
<body class="login auth-page">
<div class="auth-layout">
  <aside class="auth-side">
    <div class="auth-side-top"><a class="auth-home-link" href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Home</a><a class="auth-brandbar" href="index.php"><span class="auth-brandmark">E</span><span><strong>EquipTrack</strong><small>School equipment system</small></span></a></div>
    <div class="auth-side-copy"><span class="auth-kicker">FIRST-RUN SETUP</span><h2>Create your administrator account.</h2><p>This setup only creates the first admin or replaces its temporary starter account.</p></div>
    <span class="auth-side-footer">&copy; <?= date('Y') ?> EquipTrack</span>
  </aside>
  <main class="auth-main">
    <section class="auth-card">
      <div class="auth-heading"><h1>First administrator</h1><p>Choose the account you will use to manage EquipTrack.</p></div>
      <?php if ($created): ?>
        <div class="alert ok" role="status">Administrator account is ready. Sign in with the username and password you just set.</div>
        <a class="btn auth-submit" href="login.php?login_type=admin">Go to admin sign in</a>
      <?php elseif (!$setupAvailable): ?>
        <div class="alert err" role="status"><?= e($error ?: 'An administrator account already exists. Sign in or ask the current administrator for access.') ?></div>
        <a class="btn auth-submit" href="login.php?login_type=admin">Go to admin sign in</a>
      <?php else: ?>
        <?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="login-box">
          <?= csrf_field() ?>
          <label><span class="auth-label">Private setup key</span><input type="password" name="setup_key" required autocomplete="off"></label>
          <label><span class="auth-label">Full name</span><input name="full_name" maxlength="100" required autocomplete="name" value="<?= e($fullName) ?>"></label>
          <label><span class="auth-label">Admin username</span><input name="username" minlength="3" maxlength="50" pattern="[A-Za-z0-9_.-]+" required autocomplete="username" value="<?= e($username) ?>"></label>
          <label><span class="auth-label">Password</span><input type="password" name="password" minlength="<?= ADMIN_PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password"></label>
          <label><span class="auth-label">Confirm password</span><input type="password" name="confirm_password" minlength="<?= ADMIN_PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password"></label>
          <p class="muted">Use at least <?= ADMIN_PASSWORD_MIN_LENGTH ?> characters, including uppercase and lowercase letters, a number, and a symbol.</p>
          <button class="btn auth-submit">Create admin account</button>
        </form>
      <?php endif; ?>
    </section>
  </main>
</div>
<script src="<?= e(rtrim(BASE_URL, '/')) ?>/assets/theme.js" defer></script></body>
</html>
