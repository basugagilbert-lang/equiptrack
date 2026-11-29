<?php
require_once __DIR__ . '/two_factor.php';

function admin_record_failure($adminId) {
    global $pdo;
    $increment = $pdo->prepare('UPDATE admins SET failed_attempts=failed_attempts+1 WHERE id=?');
    $increment->execute([(int)$adminId]);
    $query = $pdo->prepare('SELECT failed_attempts FROM admins WHERE id=?');
    $query->execute([(int)$adminId]);
    if ((int)$query->fetchColumn() >= 5) {
        $lock = $pdo->prepare('UPDATE admins SET locked_until=DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id=?');
        $lock->execute([(int)$adminId]);
    }
}

function admin_clear_failures($adminId) {
    global $pdo;
    $query = $pdo->prepare('UPDATE admins SET failed_attempts=0, locked_until=NULL WHERE id=?');
    $query->execute([(int)$adminId]);
}

function admin_finish_login($admin) {
    global $pdo;
    admin_clear_failures((int)$admin['id']);
    $update = $pdo->prepare('UPDATE admins SET last_login=NOW() WHERE id=?');
    $update->execute([(int)$admin['id']]);
    session_regenerate_id(true);
    unset(
        $_SESSION['pending_admin_2fa'],
        $_SESSION['uid'],
        $_SESSION['bid'],
        $_SESSION['login_failures'],
        $_SESSION['login_locked_until']
    );
    $_SESSION['admin_id'] = (int)$admin['id'];
    $_SESSION['user_id'] = (int)$admin['id'];
    $_SESSION['user_type'] = 'admin';
    $_SESSION['full_name'] = $admin['full_name'];
    $_SESSION['admin_name'] = $admin['full_name'];
    $_SESSION['name'] = $admin['full_name'];
    $_SESSION['role'] = $admin['role'];
}

function admin_trusted_device_is_valid($adminId) {
    global $pdo;
    $cookie = $_COOKIE['equiptrack_admin_trust'] ?? '';
    if (!is_string($cookie) || !preg_match('/^[a-f0-9]{64}$/i', $cookie)) return false;
    $query = $pdo->prepare(
        'SELECT id FROM admin_trusted_devices
         WHERE admin_id=? AND token_hash=? AND expires_at>NOW() LIMIT 1'
    );
    $query->execute([(int)$adminId, hash('sha256', $cookie)]);
    return (bool)$query->fetchColumn();
}

function admin_create_trusted_device($adminId) {
    global $pdo;
    $rawToken = bin2hex(random_bytes(32));
    $userAgent = isset($_SERVER['HTTP_USER_AGENT']) && is_string($_SERVER['HTTP_USER_AGENT'])
        ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255)
        : '';
    $save = $pdo->prepare(
        'INSERT INTO admin_trusted_devices (admin_id, token_hash, user_agent, expires_at)
         VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY))'
    );
    $save->execute([(int)$adminId, hash('sha256', $rawToken), $userAgent]);
    $basePath = parse_url(APP_BASE_URL, PHP_URL_PATH);
    $cookiePath = rtrim(is_string($basePath) ? $basePath : '', '/') . '/';
    $secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower($_SERVER['HTTPS']) !== 'off';
    setcookie('equiptrack_admin_trust', $rawToken, [
        'expires' => time() + (30 * 24 * 60 * 60),
        'path' => $cookiePath,
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}
