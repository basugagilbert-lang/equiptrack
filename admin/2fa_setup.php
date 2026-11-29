<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/two_factor.php';
require_once __DIR__ . '/../includes/admin_audit.php';
$title = 'Two-factor authentication';
$adminId = (int)$_SESSION['admin_id'];
$error = '';
$currentQuery = $pdo->prepare('SELECT password_hash, two_factor_enabled, two_factor_secret FROM admins WHERE id=?');
$currentQuery->execute([$adminId]);
$currentAdmin = $currentQuery->fetch();
$twoFactorEnabled = (bool)$currentAdmin['two_factor_enabled'];
$backupCodes = isset($_SESSION['new_admin_backup_codes']) && is_array($_SESSION['new_admin_backup_codes'])
    ? $_SESSION['new_admin_backup_codes']
    : [];
unset($_SESSION['new_admin_backup_codes']);

if (!$twoFactorEnabled) {
    if (empty($_SESSION['two_factor_setup_secret'])) {
        $_SESSION['two_factor_setup_secret'] = totp_new_secret();
    }
    $setupSecret = (string)$_SESSION['two_factor_setup_secret'];
    try {
        totp_encryption_key();
        $qrCode = totp_qr_data_uri(totp_provisioning_uri($setupSecret));
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
        $qrCode = '';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    if ($action === 'enable' && !$twoFactorEnabled) {
        $code = isset($_POST['code']) && is_string($_POST['code']) ? trim($_POST['code']) : '';
        if ($error !== '') {
            $error = 'Configure the TOTP encryption key before enabling two-factor authentication.';
        } elseif (!totp_verify_code($setupSecret, $code)) {
            $error = 'That authenticator code is invalid. Check the device time and try again.';
        } else {
            $newCodes = [];
            $pdo->beginTransaction();
            try {
                $encryptedSecret = totp_encrypt_secret($setupSecret);
                $enable = $pdo->prepare(
                    'UPDATE admins SET two_factor_enabled=1, two_factor_secret=?, two_factor_enabled_at=NOW()
                     WHERE id=? AND two_factor_enabled=0'
                );
                $enable->execute([$encryptedSecret, $adminId]);
                if ($enable->rowCount() !== 1) throw new RuntimeException('Two-factor authentication has already changed.');
                $saveCode = $pdo->prepare('INSERT INTO admin_backup_codes (admin_id, code_hash) VALUES (?, ?)');
                for ($i = 0; $i < 8; $i++) {
                    $backup = admin_backup_code_create();
                    $saveCode->execute([$adminId, $backup['hash']]);
                    $newCodes[] = $backup['code'];
                }
                admin_audit($adminId, 'two_factor_enabled', $adminId, 'Admin enabled TOTP.');
                $pdo->commit();
                unset($_SESSION['two_factor_setup_secret']);
                $_SESSION['new_admin_backup_codes'] = $newCodes;
                session_regenerate_id(true);
                flash('Two-factor authentication enabled.');
                redirect('2fa_setup.php');
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $exception;
            }
        }
    } elseif ($action === 'regenerate_backup_codes' && $twoFactorEnabled) {
        $password = isset($_POST['current_password']) && is_string($_POST['current_password']) ? $_POST['current_password'] : '';
        if (!password_verify($password, $currentAdmin['password_hash'])) {
            $error = 'Current password is incorrect.';
        } else {
            $newCodes = [];
            $pdo->beginTransaction();
            try {
                $pdo->prepare('DELETE FROM admin_backup_codes WHERE admin_id=?')->execute([$adminId]);
                $saveCode = $pdo->prepare('INSERT INTO admin_backup_codes (admin_id, code_hash) VALUES (?, ?)');
                for ($i = 0; $i < 8; $i++) {
                    $backup = admin_backup_code_create();
                    $saveCode->execute([$adminId, $backup['hash']]);
                    $newCodes[] = $backup['code'];
                }
                admin_audit($adminId, 'backup_codes_regenerated', $adminId, 'Admin regenerated backup codes.');
                $pdo->commit();
                $_SESSION['new_admin_backup_codes'] = $newCodes;
                session_regenerate_id(true);
                flash('New backup codes generated. Previous codes are no longer valid.');
                redirect('2fa_setup.php');
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $exception;
            }
        }
    } elseif ($action === 'disable' && $twoFactorEnabled) {
        $password = isset($_POST['current_password']) && is_string($_POST['current_password']) ? $_POST['current_password'] : '';
        $code = isset($_POST['code']) && is_string($_POST['code']) ? trim($_POST['code']) : '';
        if (!password_verify($password, $currentAdmin['password_hash'])) {
            $error = 'Current password is incorrect.';
        } else {
            try {
                $secret = totp_decrypt_secret($currentAdmin['two_factor_secret']);
            } catch (RuntimeException $exception) {
                $secret = '';
                $error = 'Two-factor settings could not be decrypted. Check the configured encryption key.';
            }
            if ($error === '' && !totp_verify_code($secret, $code)) {
                $error = 'A valid authenticator code is required to disable two-factor authentication.';
            }
            if ($error === '') {
                $pdo->beginTransaction();
                try {
                    $disable = $pdo->prepare(
                        'UPDATE admins SET two_factor_enabled=0, two_factor_secret=NULL, two_factor_enabled_at=NULL
                         WHERE id=?'
                    );
                    $disable->execute([$adminId]);
                    $pdo->prepare('DELETE FROM admin_backup_codes WHERE admin_id=?')->execute([$adminId]);
                    $pdo->prepare('DELETE FROM admin_trusted_devices WHERE admin_id=?')->execute([$adminId]);
                    admin_audit($adminId, 'two_factor_disabled', $adminId, 'Admin disabled TOTP.');
                    $pdo->commit();
                    $cookiePath = rtrim((string)parse_url(APP_BASE_URL, PHP_URL_PATH), '/') . '/';
                    setcookie('equiptrack_admin_trust', '', [
                        'expires' => time() - 3600,
                        'path' => $cookiePath,
                        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower($_SERVER['HTTPS']) !== 'off',
                        'httponly' => true,
                        'samesite' => 'Strict',
                    ]);
                    session_regenerate_id(true);
                    flash('Two-factor authentication disabled.');
                    redirect('2fa_setup.php');
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $exception;
                }
            }
        }
    } else {
        $error = 'Choose a valid two-factor action.';
    }
}

$backupCountQuery = $pdo->prepare('SELECT COUNT(*) FROM admin_backup_codes WHERE admin_id=? AND used_at IS NULL');
$backupCountQuery->execute([$adminId]);
$backupCount = (int)$backupCountQuery->fetchColumn();
include __DIR__ . '/../includes/admin_header.php';
?>
<?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($backupCodes): ?>
<section class="form-card" aria-live="polite">
  <h2>Save your one-time backup codes</h2>
  <p class="alert warnbar">Each code works once. Save these now; they will not be shown again.</p>
  <ol><?php foreach ($backupCodes as $code): ?><li><code><?= e($code) ?></code></li><?php endforeach; ?></ol>
</section>
<?php endif; ?>
<?php if (!$twoFactorEnabled): ?>
<section>
  <h2>Enroll an authenticator app</h2>
  <p>Scan this locally generated QR code with an authenticator app, or enter the secret manually.</p>
  <?php if ($qrCode !== ''): ?><img class="totp-qr" width="220" height="220" src="<?= e($qrCode) ?>" alt="Authenticator setup QR code"><?php endif; ?>
  <?php if ($qrCode !== '' && isset($setupSecret)): ?><p>Manual secret: <code><?= e($setupSecret) ?></code></p><?php endif; ?>
  <p class="muted">The secret is encrypted before it is stored. Enter a current six-digit code to confirm enrollment.</p>
  <form method="post" class="grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="enable">
    <label>Six-digit authenticator code<input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code"></label>
    <div class="actions"><button class="btn" <?= $qrCode === '' ? 'disabled' : '' ?>>Enable 2FA</button></div>
  </form>
</section>
<?php else: ?>
<section>
  <h2>Two-factor authentication is enabled</h2>
  <p><?= $backupCount ?> unused backup code(s) remain.</p>
  <form method="post" class="grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="regenerate_backup_codes">
    <label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>
    <div class="actions"><button class="btn">Regenerate backup codes</button></div>
  </form>
</section>
<section>
  <h2>Disable 2FA</h2>
  <form method="post" class="grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="disable">
    <label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>
    <label>Current six-digit authenticator code<input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code"></label>
    <div class="actions"><button class="btn ghost">Disable 2FA</button></div>
  </form>
</section>
<?php endif; ?>
<p><a class="btn ghost" href="profile.php">Back to profile</a></p>
<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
