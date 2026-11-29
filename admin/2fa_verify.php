<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/two_factor.php';
require_once __DIR__ . '/../includes/admin_session.php';
require_once __DIR__ . '/../includes/admin_audit.php';

if (empty($_SESSION['pending_admin_2fa']['admin_id'])
    || !isset($_SESSION['pending_admin_2fa']['issued_at'])
    || time() - (int)$_SESSION['pending_admin_2fa']['issued_at'] > 600) {
    unset($_SESSION['pending_admin_2fa']);
    redirect('../index.php?login_type=admin');
}
$adminId = (int)$_SESSION['pending_admin_2fa']['admin_id'];
$adminQuery = $pdo->prepare(
    'SELECT id, username, full_name, role, active, failed_attempts, locked_until,
            must_change_password, two_factor_secret, two_factor_enabled
     FROM admins WHERE id=?'
);
$adminQuery->execute([$adminId]);
$admin = $adminQuery->fetch();
if (!$admin || !(int)$admin['active'] || !(int)$admin['two_factor_enabled']
    || ($admin['locked_until'] !== null && strtotime($admin['locked_until']) > time())) {
    unset($_SESSION['pending_admin_2fa']);
    redirect('../index.php?login_type=admin');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = isset($_POST['code']) && is_string($_POST['code']) ? trim($_POST['code']) : '';
    $verified = false;
    $usedBackup = false;
    try {
        $secret = totp_decrypt_secret($admin['two_factor_secret']);
        if (totp_verify_code($secret, $code)) {
            $verified = true;
        } else {
            $normalized = admin_backup_code_normalize($code);
            if ($normalized !== '') {
                $pdo->beginTransaction();
                $backupCodes = $pdo->prepare(
                    'SELECT id, code_hash FROM admin_backup_codes
                     WHERE admin_id=? AND used_at IS NULL FOR UPDATE'
                );
                $backupCodes->execute([$adminId]);
                $providedHash = hash('sha256', $normalized);
                foreach ($backupCodes->fetchAll() as $backupCode) {
                    if (hash_equals($backupCode['code_hash'], $providedHash)) {
                        $markUsed = $pdo->prepare(
                            'UPDATE admin_backup_codes SET used_at=NOW() WHERE id=? AND used_at IS NULL'
                        );
                        $markUsed->execute([(int)$backupCode['id']]);
                        $verified = $markUsed->rowCount() === 1;
                        $usedBackup = $verified;
                        break;
                    }
                }
                $pdo->commit();
            }
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('EquipTrack 2FA verification could not complete.');
        $error = 'Two-factor verification is temporarily unavailable. Contact the administrator.';
    }

    if ($verified) {
        if ($usedBackup) admin_audit($adminId, 'backup_code_used', $adminId, 'One-time backup code used at sign-in.');
        if (isset($_POST['trust_device']) && $_POST['trust_device'] === '1') {
            admin_create_trusted_device($adminId);
        }
        admin_finish_login($admin);
        redirect(!empty($admin['must_change_password']) ? 'account.php' : 'dashboard.php');
    }
    if ($error === '') {
        admin_audit($adminId, 'two_factor_verification_failed', $adminId, 'Admin sign-in verification failed.');
        admin_record_failure($adminId);
        $attempts = $pdo->prepare('SELECT failed_attempts, locked_until FROM admins WHERE id=?');
        $attempts->execute([$adminId]);
        $lockState = $attempts->fetch();
        if ($lockState && $lockState['locked_until'] !== null && strtotime($lockState['locked_until']) > time()) {
            unset($_SESSION['pending_admin_2fa']);
            $error = 'Too many verification attempts. Sign in again after the lock expires.';
        } else {
            $error = 'Invalid code. Try again or use an unused backup code.';
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Verify admin sign-in | EquipTrack</title>
  <link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/style.css?v=<?= e(filemtime(__DIR__ . '/../assets/style.css')) ?>">
</head>
<body class="login">
<main class="login-box wide">
  <h1>Verify your identity</h1>
  <p>Enter a six-digit authenticator code or an unused backup code.</p>
  <?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="grid">
    <?= csrf_field() ?>
    <label>Authenticator or backup code
      <input name="code" required autocomplete="one-time-code" autofocus>
    </label>
    <label class="registration-setting">
      <input type="checkbox" name="trust_device" value="1">
      Trust this device for 30 days
    </label>
    <div class="actions"><button class="btn">Verify and sign in</button></div>
  </form>
  <p><a href="../index.php?login_type=admin">Cancel and return to admin sign in</a></p>
</main>
<script src="<?= e(rtrim(BASE_URL, '/')) ?>/assets/theme.js" defer></script></body>
</html>
