<?php
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/admin_audit.php';

function valid_birthday($value) {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return false;
    $birthday = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $birthday instanceof DateTimeImmutable
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $birthday->format('Y-m-d') === $value
        && $birthday <= new DateTimeImmutable('today');
}

function auth_security_cleanup() {
    if (random_int(1, 100) !== 1) return;
    $pdo = $GLOBALS['pdo'];
    $pdo->exec('DELETE FROM password_resets WHERE expires_at < NOW() OR (used_at IS NOT NULL AND used_at < DATE_SUB(NOW(), INTERVAL 1 DAY))');
    $pdo->exec('DELETE FROM password_reset_attempts WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)');
    $pdo->exec('DELETE FROM admin_trusted_devices WHERE expires_at < NOW()');
}

function password_reset_roles() {
    return ['student', 'instructor', 'staff', 'admin'];
}

function password_reset_find_account($type, $identifier, $email) {
    global $pdo;
    if (!in_array($type, password_reset_roles(), true) || $identifier === ''
        || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        return null;
    }

    if ($type === 'student') {
        $query = $pdo->prepare(
            "SELECT u.id, u.email, u.full_name
             FROM users u JOIN borrowers b ON b.id=u.borrower_id
             WHERE u.role='student' AND u.active=1 AND b.type='Student'
               AND b.id_number=? AND u.email=? LIMIT 1"
        );
    } elseif ($type === 'instructor') {
        $query = $pdo->prepare(
            "SELECT id, email, full_name FROM instructors
             WHERE employee_id=? AND email=? AND status='active' LIMIT 1"
        );
    } elseif ($type === 'staff') {
        $query = $pdo->prepare(
            "SELECT id, email, full_name FROM staff
             WHERE employee_id=? AND email=? AND status='active' LIMIT 1"
        );
    } else {
        $query = $pdo->prepare(
            "SELECT id, email, full_name FROM admins
             WHERE username=? AND email=? AND active=1
               AND (locked_until IS NULL OR locked_until<=NOW()) LIMIT 1"
        );
    }
    $query->execute([$identifier, $email]);
    return $query->fetch() ?: null;
}

function request_password_reset($type, $identifier, $email) {
    global $pdo;
    $account = password_reset_find_account($type, $identifier, $email);
    $ipAddress = isset($_SERVER['REMOTE_ADDR']) && filter_var($_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP)
        ? $_SERVER['REMOTE_ADDR']
        : '0.0.0.0';
    $lockName = 'pwreset:' . substr(hash('sha256', $ipAddress), 0, 56);
    $lockQuery = $pdo->prepare('SELECT GET_LOCK(?, 3)');
    $lockQuery->execute([$lockName]);
    if ((int)$lockQuery->fetchColumn() !== 1) return null;

    try {
        $attempt = $pdo->prepare(
            'INSERT INTO password_reset_attempts (ip_address, user_type, user_id) VALUES (?, ?, ?)'
        );
        $attempt->execute([
            $ipAddress,
            $account ? $type : null,
            $account ? (int)$account['id'] : null,
        ]);
        $ipCount = $pdo->prepare(
            'SELECT COUNT(*) FROM password_reset_attempts
             WHERE ip_address=? AND created_at>=DATE_SUB(NOW(), INTERVAL 1 HOUR)'
        );
        $ipCount->execute([$ipAddress]);
        if ((int)$ipCount->fetchColumn() > 10 || !$account) return null;

        $accountCount = $pdo->prepare(
            'SELECT COUNT(*) FROM password_reset_attempts
             WHERE user_type=? AND user_id=? AND created_at>=DATE_SUB(NOW(), INTERVAL 1 HOUR)'
        );
        $accountCount->execute([$type, (int)$account['id']]);
        if ((int)$accountCount->fetchColumn() > 3) return null;
    } finally {
        $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lockName]);
    }

    $rawToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);
    $ipAddressForToken = $ipAddress;
    $save = $pdo->prepare(
        'INSERT INTO password_resets (user_type, user_id, token_hash, expires_at, ip_address)
         VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE), ?)'
    );
    $save->execute([$type, (int)$account['id'], $tokenHash, $ipAddressForToken]);
    $link = APP_BASE_URL . '/reset_password.php?token=' . rawurlencode($rawToken);
    $safeLink = e($link);
    $subject = 'Reset your EquipTrack password';
    $html = '<p>Use the link below to reset your EquipTrack password. It expires in 30 minutes.</p>'
        . '<p><a href="' . $safeLink . '">Reset password</a></p>'
        . '<p>If you did not request this, ignore this email.</p>';
    $text = "Reset your EquipTrack password using this link (expires in 30 minutes):\n"
        . $link . "\n\nIf you did not request this, ignore this email.";
    try {
        equipment_mail($account['email'], $subject, $html, $text, $link);
        if (MAIL_DEV_MODE) $_SESSION['password_reset_dev_link'] = $link;
    } catch (Throwable $exception) {
        $delete = $pdo->prepare('DELETE FROM password_resets WHERE token_hash=?');
        $delete->execute([$tokenHash]);
        error_log('EquipTrack password reset email delivery failed.');
    }
    return null;
}

function password_meets_policy($type, $password, $minimumLength = null) {
    if (!in_array($type, ['student', 'instructor', 'staff', 'admin'], true) || !is_string($password)
        || ($minimumLength !== null && (!is_int($minimumLength) || $minimumLength < 1))) {
        return false;
    }

    $minimumLength = max(
        $type === 'admin' ? ADMIN_PASSWORD_MIN_LENGTH : PASSWORD_MIN_LENGTH,
        $minimumLength === null ? 0 : $minimumLength
    );
    if (strlen($password) < $minimumLength
        || !preg_match('/[A-Z]/', $password)
        || !preg_match('/[a-z]/', $password)
        || !preg_match('/[0-9]/', $password)
        || ($type === 'admin' && !preg_match('/[^A-Za-z0-9]/', $password))) {
        return false;
    }

    $commonPasswords = [
        'admin123',
        'password',
        'password123',
        '12345678',
        'qwerty123',
        'letmein',
        'welcome123',
        'iloveyou',
        'admin123456!',
        'password123!',
        'password1234',
        'qwerty123!',
        'welcome123!',
        'letmein123!',
        'adminpassword',
    ];
    return !in_array(strtolower($password), $commonPasswords, true);
}

function password_policy_message($type, $minimumLength = null) {
    if ($type === 'admin') {
        return 'Admin passwords must be at least ' . ADMIN_PASSWORD_MIN_LENGTH
            . ' characters and include uppercase, lowercase, a number, and a symbol. Avoid common passwords.';
    }
    $minimumLength = max(
        PASSWORD_MIN_LENGTH,
        is_int($minimumLength) ? $minimumLength : 0
    );
    return 'Password must be at least ' . $minimumLength
        . ' characters and include uppercase, lowercase, and a number. Avoid common passwords.';
}

function complete_password_reset($rawToken, $password) {
    global $pdo;
    if (!is_string($rawToken) || !preg_match('/^[a-f0-9]{64}$/i', $rawToken)) return false;
    $tokenHash = hash('sha256', $rawToken);
    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare(
            'SELECT user_type, user_id FROM password_resets
             WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW() FOR UPDATE'
        );
        $find->execute([$tokenHash]);
        $token = $find->fetch();
        if (!$token) {
            $pdo->rollBack();
            return false;
        }

        $type = $token['user_type'];
        $id = (int)$token['user_id'];
        if ($type === 'student') {
            $accountQuery = $pdo->prepare("SELECT id, email, full_name FROM users WHERE id=? AND role='student' AND active=1 FOR UPDATE");
        } elseif ($type === 'instructor') {
            $accountQuery = $pdo->prepare("SELECT id, email, full_name FROM instructors WHERE id=? AND status='active' FOR UPDATE");
        } elseif ($type === 'staff') {
            $accountQuery = $pdo->prepare("SELECT id, email, full_name FROM staff WHERE id=? AND status='active' FOR UPDATE");
        } else {
            $accountQuery = $pdo->prepare(
                "SELECT id, email, full_name FROM admins WHERE id=? AND active=1
                 AND (locked_until IS NULL OR locked_until<=NOW()) FOR UPDATE"
            );
        }
        $accountQuery->execute([$id]);
        $account = $accountQuery->fetch();
        if (!$account) {
            $pdo->rollBack();
            return false;
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($type === 'student') {
            $update = $pdo->prepare("UPDATE users SET password=?, must_change_password=0 WHERE id=? AND role='student'");
        } elseif ($type === 'instructor' || $type === 'staff') {
            $table = $type === 'instructor' ? 'instructors' : 'staff';
            $update = $pdo->prepare("UPDATE {$table} SET password_hash=?, must_change_password=0 WHERE id=?");
        } else {
            $update = $pdo->prepare(
                'UPDATE admins SET password_hash=?, failed_attempts=0, locked_until=NULL,
                 must_change_password=0 WHERE id=?'
            );
        }
        $update->execute([$hash, $id]);
        $deleteTokens = $pdo->prepare('DELETE FROM password_resets WHERE user_type=? AND user_id=?');
        $deleteTokens->execute([$type, $id]);
        if ($type === 'admin') admin_audit($id, 'password_reset', $id, 'Password reset through email token.');
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }

    $subject = 'Your EquipTrack password was changed';
    $html = '<p>Your EquipTrack password was changed successfully.</p>'
        . '<p>If you did not make this change, contact the system administrator immediately.</p>';
    $text = "Your EquipTrack password was changed successfully.\n\n"
        . 'If you did not make this change, contact the system administrator immediately.';
    try {
        equipment_mail($account['email'], $subject, $html, $text);
    } catch (Throwable $exception) {
        error_log('EquipTrack password-change confirmation email delivery failed.');
    }
    return true;
}
